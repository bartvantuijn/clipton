<?php

namespace App\Console\Commands;

use App\Models\Publication;
use App\Models\User;
use App\Services\YouTubeService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ImportPublications extends Command
{
    protected $signature = 'clipton:import-publications {--apply : Save verified publications}';

    protected $description = 'Read a Shorts published.json register from standard input and match it to the connected channel';

    public function handle(YouTubeService $youtube): int
    {
        $register = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        $rows = $this->prepare($register, $youtube);
        $this->info(count($register) . ' references, ' . count(array_unique($register)) . ' videos, ' . count($rows) . ' verified new publications.');
        if ($this->option('apply')) {
            DB::transaction(function () use ($rows): void {
                foreach ($rows as $row) {
                    Publication::create($row);
                }
            });
            $this->info('Import complete.');
        }

        return self::SUCCESS;
    }

    public function prepare(array $register, YouTubeService $youtube): array
    {
        $owner = User::sole();
        $channel = $owner->channel_stats['id'] ?? null;
        if (! $channel || $youtube->channel($owner)['id'] !== $channel) {
            throw new RuntimeException('Check the connected channel.');
        }

        $sources = [];
        foreach ($register as $key => $id) {
            if (! preg_match('/^[a-zA-Z0-9_-]{11}$/D', $id) || ! preg_match('/^(.+):([0-9]+(?:\.[0-9]+)?)$/D', $key, $parts)) {
                throw new RuntimeException('Invalid publication entry.');
            }
            $name = basename($parts[1]);
            $source = preg_match('/^twitch-([0-9]+)\.mp4$/D', $name, $match) ? 'twitch-' . $match[1] : 'local-' . hash('sha256', $name);
            $sources[$id][] = $source . ':' . $parts[2];
        }

        $rows = [];
        $existing = Publication::whereNotNull('youtube_id')->pluck('youtube_id')->all();
        foreach (array_chunk(array_diff(array_keys($sources), $existing), 50) as $ids) {
            $items = $youtube->videos($owner, $ids)->keyBy('id');
            foreach ($ids as $id) {
                $video = $items->get($id);
                if (! $video || ($video['snippet']['channelId'] ?? null) !== $channel) {
                    $this->warn('Skipped unavailable or foreign video ' . $id);

                    continue;
                }

                $rows[] = [
                    'youtube_id' => $id,
                    'channel' => $channel,
                    'moment' => 'shorts:' . $id,
                    'legacy_sources' => $sources[$id],
                    'title' => $video['snippet']['title'],
                    'visibility' => $video['status']['privacyStatus'],
                    'made_for_kids' => $video['status']['madeForKids'] ?? false,
                    'state' => 'uploaded',
                    'uploaded_at' => Carbon::parse($video['snippet']['publishedAt'])->utc(),
                    'statistics' => $youtube->metrics($video),
                ];
            }
        }

        return $rows;
    }
}
