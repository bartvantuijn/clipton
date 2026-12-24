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

    public function path(): string
    {
        return "clips/{$this->stream_id}/{$this->start}.mp4";
    }
}
