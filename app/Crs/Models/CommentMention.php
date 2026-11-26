<?php

namespace App\Crs\Models;

use Database\Factories\CommentMentionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommentMention extends Model
{
    /** @use HasFactory<CommentMentionFactory> */
    use HasFactory;

    protected $fillable = [
        'comment_id',
        'mentioned_user_id',
    ];

    public function comment(): BelongsTo
    {
        return $this->belongsTo(ProgramComment::class, 'comment_id');
    }

    public function mentionedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mentioned_user_id');
    }
}
