<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stream extends Model
{
    protected $fillable = ['fingerprint', 'twitch_id', 'name', 'source', 'length', 'limit', 'spacing', 'duration', 'status', 'expires_at'];

    protected function casts(): array
    {
        return ['broadcast_at' => 'datetime', 'analysis' => 'array', 'expires_at' => 'datetime'];
    }

    public function clips(): HasMany
    {
        return $this->hasMany(Clip::class);
    }
}
