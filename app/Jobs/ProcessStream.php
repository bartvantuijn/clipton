<?php

namespace App\Jobs;

use App\Models\Publication;
use App\Models\Stream;
use App\Models\User;
use App\Services\HighlightAnalysis;
use App\Services\HighlightDetector;
use App\Services\TwitchService;
use App\Services\VideoProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class ProcessStream implements ShouldQueue
{
    use Queueable;

    public int $timeout = 21600;

    public int $tries = 1;

    public function __construct(public int $id) {}

    public function handle(VideoProcessor $video, HighlightDetector $detector, TwitchService $twitch, HighlightAnalysis $analysis): void
    {
        $stream = Stream::find($this->id);
        if (! $stream || $stream->status !== 'queued') {
            return;
        }

        $disk = Storage::disk('local');
        if ($stream->twitch_id && ! $disk->exists($stream->source)) {
            $stream->update(['status' => 'Downloading Twitch broadcast']);
            $twitch->download($stream);
        }

        $path = $disk->path($stream->source);
        $stream->update(['status' => 'Inspecting']);
        [$duration, $audio] = $video->inspect($path);
        $stream->update(['duration' => $duration, 'status' => 'Analyzing audio']);
        $levels = $audio ? $video->samples($path, $duration, true) : [];
        $stream->update(['status' => 'Analyzing video']);
        $motion = $video->samples($path, $duration, false);
        $budget = User::where('ai_enabled', true)->value('ai_limit') ?? 0;
        $excluded = $stream->clips()->get(['start', 'duration'])->toArray();
        if ($stream->twitch_id) {
            foreach (Publication::historicalStarts('twitch-' . $stream->twitch_id) as $start) {
                $excluded[] = ['start' => $start, 'duration' => 20];
            }
        }
        $moments = $detector->select($levels, $motion, $duration, $stream->length, max($stream->limit, $budget), $stream->spacing, $excluded);
        $moments = $analysis->rank($stream, $path, $moments);

        $disk->makeDirectory("clips/{$stream->id}");
        foreach ($moments as $i => $moment) {
            $stream->update(['status' => 'Rendering ' . ($i + 1) . ' of ' . count($moments)]);
            if ($stream->clips()->where('start', $moment['start'])->exists()) {
                continue;
            }

            unset($moment['peak']);
            $clip = $stream->clips()->make($moment);
            $video->render($path, $disk->path($clip->path()), $clip->start, $clip->duration);
            $clip->save();
        }

        $stream->update(['status' => 'complete', 'expires_at' => null]);
    }

    public function failed(): void
    {
        Stream::whereKey($this->id)->update(['status' => 'failed']);
    }
}
