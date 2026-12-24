<?php

namespace App\Console\Commands;

use App\Models\Stream;
use App\Models\User;
use App\Services\HighlightAnalysis;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AssessMissing extends Command implements Isolatable
{
    protected $signature = 'clipton:assess-missing {stream : Local recording ID}';

    protected $description = 'Assess unscored clips within the remaining recording budget without changing review decisions';

    public function handle(HighlightAnalysis $analysis): int
    {
        $stream = Stream::findOrFail($this->argument('stream'));
        $disk = Storage::disk('local');
        if ($stream->status !== 'complete' || ! $disk->exists($stream->source)) {
            $this->error('A completed recording with a saved source is required.');

            return self::FAILURE;
        }

        $moments = collect($stream->analysis)->keyBy('start');
        $clips = $stream->clips()->whereNull('score')->whereNull('removed_at')->orderBy('id')->get();
        foreach ($clips as $index => $clip) {
            $owner = User::sole();
            if (! $owner->ai_enabled || ! $owner->openai_key || $stream->ai_requests >= $owner->ai_limit) {
                $this->error('Check AI access and the remaining request budget.');

                return self::FAILURE;
            }
            $moment = $moments->get($clip->start) ?? [
                'start' => $clip->start,
                'duration' => $clip->duration,
                'peak' => $clip->start + intdiv($clip->duration, 2),
            ];
            $result = $analysis->assess($owner, $stream, $disk->path($stream->source), $moment);
            if (! $result) {
                $this->error('Analysis stopped. Completed assessments are saved.');

                return self::FAILURE;
            }

            DB::transaction(function () use ($stream, $clip, $result): void {
                $recording = Stream::lockForUpdate()->findOrFail($stream->id);
                $current = $recording->clips()->lockForUpdate()->findOrFail($clip->id);
                if ($current->score !== null || $current->removed_at !== null) {
                    return;
                }

                // Preserve manual titles, review order and the original retention clock.
                $result['title'] = $current->title ?? $result['title'];
                $recording->clips()->whereKey($current->id)->toBase()->update($result);
                $recording->timestamps = false;
                $recording->analysis = collect($recording->analysis)->map(fn ($item) => $item['start'] == $current->start ? array_replace($item, $result) : $item)->all();
                $recording->save();
            });
            $this->line(($index + 1) . '/' . $clips->count());
        }

        return self::SUCCESS;
    }
}
