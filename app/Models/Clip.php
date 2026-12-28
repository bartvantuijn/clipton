<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Clip extends Model
{
    protected $fillable = ['start', 'duration', 'signal', 'title', 'score', 'reason', 'profile'];

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    public function label(): string
    {
        return $this->title ?? mb_substr($this->stream->name, 0, 85) . ' · ' . gmdate('H:i:s', $this->start);
    }

    public function alreadyCovered(): bool
    {
        if ($this->stream->twitch_id && collect(Publication::historicalStarts('twitch-' . $this->stream->twitch_id))
            ->contains(fn ($start) => $start < $this->start + $this->duration && $start + 20 > $this->start)) {
            return true;
        }

        return self::where('stream_id', $this->stream_id)->whereKeyNot($this->id)
            ->whereIn('decision', ['uploaded', 'publishing', 'held'])
            ->where('start', '<', $this->start + $this->duration)
            ->whereRaw('start + duration > ?', [$this->start])->exists();
    }

    public function thumbnailPath(): string
    {
        return "clips/{$this->stream_id}/{$this->start}.jpg";
    }

    public function alternatePath(): string
    {
        return "clips/{$this->stream_id}/{$this->start}.original.mp4";
    }

    // Keep source bounds stable for duplicate detection and highlight reanalysis.
    public function playLength(): int
    {
        return $this->duration - $this->trim_start - $this->trim_end;
    }

    public function path(): string
    {
        if (! $this->trim_start && ! $this->trim_end) {
            return $this->uncutPath();
        }

        return "clips/{$this->stream_id}/{$this->start}.cut-{$this->trim_start}-{$this->trim_end}.mp4";
    }

    public function uncutPath(): string
    {
        return "clips/{$this->stream_id}/{$this->start}.mp4";
    }
}
