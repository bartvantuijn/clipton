<?php

namespace App\Services;

use App\Jobs\UploadClip;
use App\Models\Clip;
use App\Models\Publication;
use App\Models\User;
use Generator;
use Illuminate\Support\Facades\DB;

class PublishingService
{
    public function schedule(): void
    {
        if (! config('services.youtube.uploads')) {
            return;
        }

        $owner = User::where('auto_publish', true)->whereNotNull('youtube')->first();
        if (! $owner) {
            return;
        }

        foreach ($this->dueSlots($owner) as $time) {
            if ($this->reserve(null, $time->format('Y-m-d H:i'), $time->timestamp + 900)) {
                return;
            }
        }
    }

    private function dueSlots(User $owner): Generator
    {
        $now = now($owner->timezone)->startOfMinute();
        $times = explode(',', $owner->upload_times);
        for ($offset = 0; $offset < 15; $offset++) {
            $time = $now->copy()->subRealMinutes($offset);
            if (in_array($time->format('H:i'), $times, true)) {
                yield $time;
            }
        }
    }

    private function openSlots(User $owner): Generator
    {
        $now = now($owner->timezone);
        $taken = Publication::where('slot', '>=', $now->copy()->subDay()->toDateString())->pluck('slot')->flip();
        foreach ($this->dueSlots($owner) as $time) {
            if (! $taken->has($time->format('Y-m-d H:i'))) {
                yield $time;
            }
        }

        $times = explode(',', $owner->upload_times);
        for ($day = $now->copy()->startOfDay(); ; $day->addDay()) {
            foreach ($times as $clock) {
                $time = $day->copy()->setTimeFromTimeString($clock);
                // Skip missing spring minutes and slots already claimed before a clock change.
                if ($time > $now && $time->format('H:i') === $clock && ! $taken->has($time->format('Y-m-d H:i'))) {
                    yield $time;
                }
            }
        }
    }

    private function blocked(User $owner): bool
    {
        return Publication::where('state', 'inspect')->where('channel', $owner->channel_stats['id'])->exists();
    }

    private function availableMoment(Clip $clip): ?string
    {
        $source = $clip->stream->twitch_id ? 'twitch-' . $clip->stream->twitch_id : ($clip->stream->fingerprint ?? $clip->stream->source);
        $moment = $source . ':' . $clip->start;

        return $clip->alreadyCovered() || Publication::where('moment', $moment)->exists() ? null : $moment;
    }

    public function coverage(User $owner): string
    {
        if (! $owner->auto_publish || ! $owner->canUpload()) {
            return 'Auto uploads off';
        }

        $schedule = $this->forecast($owner);
        if (! $schedule) {
            return $this->blocked($owner) ? 'Uploads paused' : 'No uploads scheduled';
        }

        return count($schedule) . ' scheduled · through ' . last($schedule)->format('D j M, H:i');
    }

    public function forecast(User $owner): array
    {
        if (! $owner->auto_publish || ! $owner->canUpload() || ! $owner->upload_times || $this->blocked($owner)) {
            return [];
        }

        $slots = $this->openSlots($owner);
        $schedule = [];
        foreach (Clip::where('decision', 'approved')->whereNull('removed_at')->with('stream')->oldest('updated_at')->orderBy('id')->get() as $clip) {
            if ($this->availableMoment($clip)) {
                $schedule[$clip->id] = $slots->current();
                $slots->next();
            }
        }

        return $schedule;
    }

    public function reserve(?int $clipId, ?string $slot = null, ?int $deadline = null): bool
    {
        if (! config('services.youtube.uploads')) {
            return false;
        }

        return DB::transaction(function () use ($clipId, $slot, $deadline): bool {
            $owner = User::lockForUpdate()->first();
            if (! $owner?->canUpload() || ($slot && (! $owner->auto_publish || Publication::where('slot', $slot)->exists()))) {
                return false;
            }

            if ($slot && $this->blocked($owner)) {
                return false;
            }

            $queue = Clip::where('decision', 'approved')->when($clipId, fn ($query) => $query->whereKey($clipId))
                ->with('stream')->oldest('updated_at')->orderBy('id')->lockForUpdate()->get();
            foreach ($queue as $clip) {
                $moment = $this->availableMoment($clip);
                if (! $moment) {
                    continue;
                }

                $publication = Publication::create([
                    'clip_id' => $clip->id,
                    'moment' => $moment,
                    'channel' => $owner->channel_stats['id'],
                    'slot' => $slot,
                    'deadline' => $deadline,
                    'title' => $clip->label(),
                    'description' => $owner->description,
                    'visibility' => $owner->visibility,
                    'made_for_kids' => $owner->made_for_kids,
                ]);
                $clip->decision = 'publishing';
                $clip->save();
                UploadClip::dispatch($publication->id);

                return true;
            }

            return false;
        });
    }
}
