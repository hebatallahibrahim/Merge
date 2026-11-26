<?php

namespace App\Crs\Models;

use Database\Factories\ProgramDiscussionSubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramDiscussionSubscription extends Model
{
    /** @use HasFactory<ProgramDiscussionSubscriptionFactory> */
    use HasFactory;

    protected $fillable = [
        'program_id',
        'user_id',
        'followed_at',
        'muted_at',
        'last_read_at',
    ];

    protected function casts(): array
    {
        return [
            'followed_at' => 'datetime',
            'muted_at' => 'datetime',
            'last_read_at' => 'datetime',
        ];
    }

    public function isFollowing(): bool
    {
        return $this->followed_at !== null;
    }
    public function program(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'program_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isMuted(): bool
    {
        return $this->muted_at !== null;
    }
}
