<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Publication extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['upload_url'];

    protected function casts(): array
    {
        return ['deadline' => 'datetime', 'statistics' => 'array', 'uploaded_at' => 'datetime', 'upload_url' => 'encrypted', 'made_for_kids' => 'boolean'];
    }

    public function clip(): BelongsTo
    {
        return $this->belongsTo(Clip::class);
    }

    public function complete(string $id): void
    {
        $this->getConnection()->transaction(function () use ($id): void {
            $saved = self::whereKey($this->id)->where('state', $this->state)->whereNull('youtube_id')->update([
                'state' => 'uploaded', 'youtube_id' => $id, 'uploaded_at' => now(), 'upload_url' => null,
            ]);
            if (! $saved) {
                throw new \RuntimeException('Upload state changed.');
            }
            $this->clip()->update(['decision' => 'uploaded']);
        });
    }
}
