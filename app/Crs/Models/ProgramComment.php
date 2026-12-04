<?php

namespace App\Crs\Models;

use Database\Factories\ProgramCommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProgramComment extends Model
{
    /** @use HasFactory<ProgramCommentFactory> */
    use HasFactory;
    use SoftDeletes;

    public const DELETE_THREAD_PERMISSION = 'Delete:ProgramDiscussionThread';

    protected $fillable = [
        'program_id',
        'user_id',
        'parent_id',
        'body',
        'edited_at',
        'mentions_all',
    ];

    protected function casts(): array
    {
        return [
            'edited_at' => 'datetime',
            'mentions_all' => 'boolean',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'program_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->oldest();
    }

    public function mentions(): HasMany
    {
        return $this->hasMany(CommentMention::class, 'comment_id');
    }

    public function mentionedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'comment_mentions', 'comment_id', 'mentioned_user_id')
            ->withTimestamps();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(CommentAttachment::class, 'comment_id');
    }

    public function likes(): HasMany
    {
        return $this->hasMany(ProgramCommentLike::class, 'comment_id')->whereNotNull('liked_at');
    }

    public function isReply(): bool
    {
        return $this->parent_id !== null;
    }
}
