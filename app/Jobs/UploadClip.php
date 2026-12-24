<?php

namespace App\Jobs;

use App\Models\Publication;
use App\Models\User;
use App\Services\YouTubeService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class UploadClip implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1050;

    public function __construct(public int $id)
    {
        $this->onQueue('youtube');
    }

    public function handle(YouTubeService $youtube): void
    {
        if (! config('services.youtube.uploads')) {
            $this->failed();

            return;
        }

        if (! Publication::whereKey($this->id)->where('state', 'queued')->update(['state' => 'uploading'])) {
            return;
        }

        try {
            $publication = Publication::findOrFail($this->id);
            $owner = User::firstOrFail();
            if (! $owner->canUpload() || $owner->channel_stats['id'] !== $publication->channel || ($publication->deadline && (! $owner->auto_publish || $publication->deadline->lte(now())))) {
                $this->failed();

                return;
            }
            $youtube->upload($owner, $publication);
        } catch (Throwable) {
            $this->failed();
        }
    }

    public function failed(): void
    {
        Publication::whereKey($this->id)->whereIn('state', ['queued', 'uploading'])->update(['state' => 'inspect']);
    }
}
