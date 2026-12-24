<?php

namespace App\Services;

use App\Jobs\UploadClip;
use App\Models\Clip;
use App\Models\Publication;
use App\Models\User;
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

        $now = now($owner->timezone);
        // Include yesterday's final slot, and only claim a repeated DST minute once.
        for ($offset = 0; $offset < 15; $offset++) {
            $time = $now->copy()->subRealMinutes($offset)->startOfMinute();
            if (in_array($time->format('H:i'), explode(',', $owner->upload_times), true)
                && $this->reserve(null, $time->format('Y-m-d H:i'), $time->timestamp + 900)) {
                return;
            }
        }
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

            if ($slot && Publication::where('state', 'inspect')->where('channel', $owner->channel_stats['id'])->exists()) {
                return false;
            }

            $queue = Clip::where('decision', 'approved')->when($clipId, fn ($query) => $query->whereKey($clipId))
                ->with('stream')->oldest('updated_at')->orderBy('id')->lockForUpdate()->get();
            foreach ($queue as $clip) {
                $source = $clip->stream->twitch_id ? 'twitch-' . $clip->stream->twitch_id : ($clip->stream->fingerprint ?? $clip->stream->source);
                $moment = $source . ':' . $clip->start;
                if ($clip->alreadyCovered() || Publication::where('moment', $moment)->exists()) {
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
