<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MediaRetention
{
    public const CATEGORIES = ['source' => 'Original recordings', 'pending' => 'Pending review', 'rejected' => 'Rejected clips', 'uploaded' => 'Published clips'];

    public function clean(): void
    {
        $settings = User::first()?->retention ?? [];
        $disk = Storage::disk('local');
        foreach (self::CATEGORIES as $type => $label) {
            $days = (int) ($settings[$type] ?? 0);
            if (! in_array($days, [7, 30, 90], true)) {
                continue;
            }

            $cutoff = now()->subDays($days);
            if ($type === 'source') {
                Stream::where('status', 'complete')->where('updated_at', '<=', $cutoff)->eachById(function (Stream $stream) use ($disk, $cutoff): void {
                    DB::transaction(function () use ($stream, $disk, $cutoff): void {
                        $locked = Stream::whereKey($stream->id)->where('status', 'complete')->where('updated_at', '<=', $cutoff)->lockForUpdate()->first();
                        if ($locked && $disk->exists($locked->source)) {
                            $disk->delete($locked->source);
                        }
                    });
                });

                continue;
            }

            // Preserve offsets and decisions to avoid suggesting the same moments again.
            $eligible = Clip::whereNull('removed_at')->where('decision', $type)->where('updated_at', '<=', $cutoff);
            (clone $eligible)->eachById(function (Clip $clip) use ($eligible, $disk): void {
                DB::transaction(function () use ($eligible, $clip, $disk): void {
                    $locked = (clone $eligible)->whereKey($clip->id)->lockForUpdate()->first();
                    if ($locked && $disk->delete($locked->thumbnailPath()) && (! $locked->alternate || $disk->delete($locked->alternatePath())) && $disk->delete(array_unique([$locked->path(), $locked->uncutPath()]))) {
                        $locked->removed_at = now();
                        $locked->save();
                    }
                });
            });
        }
    }
}
