<?php

namespace App\Crs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgramCommentLike extends Model
{
    public $timestamps = false;

    protected $fillable = ['comment_id', 'user_id', 'liked_at'];

    protected function casts(): array
    {
        return ['liked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
