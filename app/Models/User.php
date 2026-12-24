<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'timezone',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'youtube',
        'openai_key',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'youtube' => 'encrypted:array',
            'channel_stats' => 'array',
            'synced_at' => 'datetime',
            'auto_publish' => 'boolean',
            'openai_key' => 'encrypted',
            'ai_enabled' => 'boolean',
            'retention' => 'array',
            'archives' => 'array',
            'seen_vods' => 'array',
            'checked_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function canUpload(): bool
    {
        return config('services.youtube.uploads') && ($this->youtube['upload_access'] ?? false);
    }
}
