<?php

use App\Models\Publication;
use App\Models\Stream;
use App\Models\User;
use App\Services\PublishingService;
use App\Services\TwitchService;
use App\Services\YouTubeService;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Schedule::call(function (): void {
    Stream::where('status', 'complete')->where('expires_at', '<=', now())->each(function (Stream $stream): void {
        if (Storage::disk('local')->delete($stream->source)) {
            $stream->update(['expires_at' => null]);
        }
    });
})->hourly();

Schedule::call(function (): void {
    $owner = User::whereNotNull('channel')->first();
    if (! $owner || $owner->checked_at?->gt(now()->subMinutes(15))) {
        return;
    }

    try {
        app(TwitchService::class)->check($owner);
    } catch (Throwable $exception) {
        User::whereKey($owner->id)->where('channel', $owner->channel)->update(['checked_at' => now(), 'check_failed' => true]);
        report($exception);
    }
})->name('twitch-archives')->everyMinute()->withoutOverlapping(5);

Schedule::call(function (): void {
    Publication::whereIn('state', ['uploading', 'queued'])->where('updated_at', '<', now()->subMinutes(20))->update(['state' => 'inspect']);
    app(PublishingService::class)->schedule();
})->name('youtube-publish')->everyMinute()->withoutOverlapping(3);

Schedule::call(function (): void {
    $owner = User::whereNotNull('youtube')->first();
    if ($owner) {
        app(YouTubeService::class)->sync($owner);
    }
})->name('youtube-statistics')->hourly()->withoutOverlapping(30);
