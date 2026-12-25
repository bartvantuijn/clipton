<?php

namespace App\Services;

use App\Jobs\ProcessStream;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class TwitchService
{
    public function check(User $owner): void
    {
        $channel = $owner->channel;
        if (! $channel) {
            return;
        }

        $result = Process::timeout(90)->run([
            'yt-dlp', '--ignore-config', '--flat-playlist', '--playlist-end', '20', '--dump-single-json',
            "https://www.twitch.tv/{$channel}/videos?filter=archives&sort=time",
        ])->throw();
        $entries = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR)['entries'] ?? null;
        if (! is_array($entries)) {
            throw new RuntimeException('Invalid Twitch response.');
        }

        DB::transaction(function () use ($owner, $channel, $entries): void {
            $user = User::lockForUpdate()->findOrFail($owner->id);
            if ($user->channel !== $channel) {
                return;
            }

            // The first successful scan establishes a baseline without importing old broadcasts.
            $archives = [];
            $seen = $user->seen_vods ?? [];
            foreach (array_reverse($entries) as $entry) {
                $id = preg_replace('/^v/', '', (string) ($entry['id'] ?? ''));
                if (! ctype_digit($id)) {
                    throw new RuntimeException('Invalid Twitch broadcast ID.');
                }
                if (str_contains($entry['thumbnail'] ?? '', '404_processing_') || ($entry['is_live'] ?? false) || in_array($entry['live_status'] ?? '', ['is_live', 'is_upcoming', 'post_live'])) {
                    continue;
                }

                $archives[$id] = mb_substr($entry['title'] ?? "Twitch {$id}", 0, 255);
                if (in_array($id, $seen, true)) {
                    continue;
                }

                $seen[] = $id;
                if ($user->seen_vods === null || Stream::where('twitch_id', $id)->exists()) {
                    continue;
                }

                $this->enqueue($user, $id, $archives[$id]);
            }

            $user->archives = $archives;
            $user->seen_vods = $seen;
            $user->checked_at = now();
            $user->check_failed = false;
            $user->save();
        });
    }

    public function enqueue(User $user, string $id, string $title): void
    {
        $stream = Stream::create([
            'twitch_id' => $id,
            'name' => $title,
            'source' => "streams/twitch-{$id}.mp4",
            'length' => $user->clip_length,
            'limit' => $user->clip_limit,
            'spacing' => $user->clip_spacing,
        ]);
        ProcessStream::dispatch($stream->id);
    }

    public function download(Stream $stream): void
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory('streams');
        $path = $disk->path($stream->source);
        $temp = $path . '.download.mp4';

        try {
            $result = Process::timeout(7200)->run([
                'yt-dlp', '--ignore-config', '--no-playlist', '--no-progress', '--no-part', '--force-overwrites',
                '--print', 'after_move:%(timestamp)s', '--no-simulate', '--match-filter', '!is_live', '--abort-on-unavailable-fragments', '--merge-output-format', 'mp4',
                '-o', $temp, "https://www.twitch.tv/videos/{$stream->twitch_id}",
            ]);
            if (! $result->successful() || ! is_file($temp) || ! rename($temp, $path)) {
                throw new RuntimeException('Twitch download unavailable.');
            }
            $timestamp = trim($result->output());
            if (ctype_digit($timestamp) && (int) $timestamp > 0) {
                $stream->broadcast_at = now()->setTimestamp((int) $timestamp);
                $stream->save();
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
