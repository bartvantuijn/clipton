<?php

namespace App\Services;

use App\Models\Publication;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class YouTubeService
{
    public const TOKEN = 'https://oauth2.googleapis.com/token';

    private const API = 'https://www.googleapis.com/youtube/v3/';

    private function client(User $owner): PendingRequest
    {
        $credentials = $owner->youtube;
        if (! $credentials) {
            throw new RuntimeException('Connect YouTube first.');
        }

        if ($credentials['expires'] <= time() + 90) {
            $token = Http::asForm()->withoutRedirecting()->timeout(15)->post(self::TOKEN, [
                'client_id' => $credentials['client_id'],
                'client_secret' => $credentials['client_secret'],
                'refresh_token' => $credentials['refresh_token'],
                'grant_type' => 'refresh_token',
            ])->throw()->json();
            $credentials['access_token'] = $token['access_token'];
            $credentials['expires'] = time() + $token['expires_in'];
            $credentials['refresh_token'] = $token['refresh_token'] ?? $credentials['refresh_token'];
            // Never restore credentials that were disconnected while refreshing.
            $owner->getConnection()->transaction(function () use ($owner, $credentials): void {
                $current = User::lockForUpdate()->findOrFail($owner->id);
                if (($current->youtube['refresh_token'] ?? null) !== $owner->youtube['refresh_token']) {
                    throw new RuntimeException('YouTube connection changed.');
                }
                $current->youtube = $credentials;
                $current->save();
                $owner->refresh();
            });
        }

        return Http::withToken($credentials['access_token'])->withoutRedirecting()->connectTimeout(10)->timeout(25);
    }

    public function channel(User $owner): array
    {
        $channel = $this->client($owner)->get(self::API . 'channels', ['mine' => 'true', 'part' => 'snippet,statistics'])->throw()->json('items.0');
        if (empty($channel['id'])) {
            throw new RuntimeException('No channel found.');
        }

        return ['id' => $channel['id'], 'title' => $channel['snippet']['title'], 'statistics' => $channel['statistics'] ?? []];
    }

    public function upload(User $owner, Publication $publication): void
    {
        if (! $owner->canUpload()) {
            throw new RuntimeException('Uploads disabled by the installation.');
        }

        $path = Storage::disk('local')->path($publication->clip->path());
        $size = filesize($path);
        $client = $this->client($owner);
        $session = $client->withHeaders(['X-Upload-Content-Type' => 'video/mp4', 'X-Upload-Content-Length' => (string) $size])
            ->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
                'snippet' => ['title' => $publication->title, 'description' => $publication->description ?? '', 'categoryId' => '20'],
                'status' => ['privacyStatus' => $publication->visibility, 'selfDeclaredMadeForKids' => $publication->made_for_kids],
            ])->throw();
        $url = $session->header('Location');
        if (! preg_match('~^https://(?:[a-z0-9-]+\.)*googleapis\.com/~i', $url)) {
            throw new RuntimeException('Invalid upload session.');
        }

        // Persist the session before sending any bytes so an interrupted upload can be checked.
        $publication->update(['upload_url' => $url]);
        $file = fopen($path, 'rb');

        try {
            $response = $this->client($owner)->timeout(900)->withBody($file, 'video/mp4')->put($url);
            if (! $response->successful() || ! $response->json('id')) {
                throw new RuntimeException('Check upload status.');
            }
            $publication->complete($response->json('id'));
        } finally {
            if (is_resource($file)) {
                fclose($file);
            }
        }
    }

    public function reconcile(User $owner, Publication $publication, ?string $videoId): bool
    {
        if ($videoId) {
            $video = $this->client($owner)->get(self::API . 'videos', ['part' => 'snippet', 'id' => $videoId])->throw()->json('items.0');
            if (($video['snippet']['channelId'] ?? null) !== $publication->channel) {
                return false;
            }
            $publication->complete($videoId);

            return true;
        }

        if (! config('services.youtube.uploads') || ! $publication->upload_url) {
            return false;
        }
        $size = Storage::disk('local')->size($publication->clip->path());
        $response = $this->client($owner)->withHeaders(['Content-Range' => 'bytes */' . $size, 'Content-Length' => '0'])
            ->withBody('', 'video/mp4')->put($publication->upload_url);
        if (! $response->successful() || ! $response->json('id')) {
            return false;
        }
        $publication->complete($response->json('id'));

        return true;
    }

    public function videos(User $owner, array $ids): Collection
    {
        return collect($this->client($owner)->get(self::API . 'videos', [
            'part' => 'snippet,statistics,status', 'id' => implode(',', $ids),
        ])->throw()->json('items'));
    }

    public function metrics(array $item): array
    {
        return [
            'views' => $item['statistics']['viewCount'] ?? null,
            'likes' => $item['statistics']['likeCount'] ?? null,
            'comments' => $item['statistics']['commentCount'] ?? null,
            'privacy' => $item['status']['privacyStatus'] ?? null,
            'status' => $item['status']['uploadStatus'] ?? null,
        ];
    }

    public function sync(User $owner): void
    {
        try {
            $channel = $this->channel($owner);
            if ($channel['id'] !== $owner->channel_stats['id']) {
                throw new RuntimeException('Reconnect YouTube.');
            }

            Publication::where('channel', $channel['id'])->where('state', 'uploaded')->chunkById(50, function ($batch) use ($owner): void {
                $videos = $this->videos($owner, $batch->pluck('youtube_id')->all())->keyBy('id');
                foreach ($batch as $publication) {
                    $item = $videos->get($publication->youtube_id);
                    $publication->update(['statistics' => $item ? $this->metrics($item) : ['unavailable' => true]]);
                }
            });
            $owner->channel_stats = $channel;
            $owner->synced_at = now();
            $owner->sync_failed = false;
        } catch (Throwable) {
            $owner->sync_failed = true;
        }
        User::whereKey($owner->id)->where('youtube', $owner->getRawOriginal('youtube'))->update($owner->getDirty());
    }
}
