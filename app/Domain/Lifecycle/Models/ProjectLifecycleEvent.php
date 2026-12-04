<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Models;

use App\Domain\Project\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The lifecycle's audit trail: a step's status changing (kind "step"),
 * or the well's position moving to another step (kind "position"), with
 * when and who. A null user is the system acting on a recorded fact.
 */
class ProjectLifecycleEvent extends Model
{
    public const KIND_STEP = 'step';

    public const KIND_POSITION = 'position';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
