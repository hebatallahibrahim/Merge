<?php

declare(strict_types=1);

namespace App\Domain\Engineering\Models;

use App\Domain\Project\Models\WellType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What must be submitted at a given stage: which documents, how many
 * photographs, which test results.
 *
 * Held as data rather than code so the list can be set and adjusted
 * without a deployment. Either general (every project, or every project
 * of one type) or belonging to one stage of a template.
 */
class StageDeliverableDefinition extends Model
{
    /**
     * What the item is, and so how it is handed in.
     *
     * No "test result": the client has test results handed in as
     * documents (5 November 2026).
     */
    public const TYPES = [
        'photo' => 'Photo',
        'video' => 'Video',
        'document' => 'Document',
        'form' => 'Form',
        'link' => 'Link',
        'text' => 'Text',
    ];

    protected $guarded = [];

    protected static function booted(): void
    {
        // An item added under a template stage belongs to that stage.
        static::saving(function (self $definition) {
            if ($definition->engineering_template_stage_id !== null) {
                $definition->stage = $definition->templateStage->stage;
            }
        });

        // Evidence handed in against an item would be cut loose from it
        // and stop counting, so an item with submissions stays. Removing
        // it from a template's list leaves it in place.
        static::deleting(fn (self $definition): bool => ! $definition->submissions()->exists());
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(StageDeliverableSubmission::class, 'definition_id');
    }

    /** Belongs to a template; changing it is for those who own templates. */
    public function isTemplateItem(): bool
    {
        return $this->engineering_template_stage_id !== null;
    }

    protected function casts(): array
    {
        return [
            'stage' => EngineeringStage::class,
            'is_required' => 'boolean',
            'is_provisional' => 'boolean',
            'minimum_count' => 'integer',
        ];
    }

    public function wellType(): BelongsTo
    {
        return $this->belongsTo(WellType::class);
    }

    public function templateStage(): BelongsTo
    {
        return $this->belongsTo(EngineeringTemplateStage::class, 'engineering_template_stage_id');
    }

    /** Answered in words rather than with a file or a link. */
    public function isText(): bool
    {
        return $this->type === 'text';
    }

    /** Handed in as a link only, never a file. */
    public function isLink(): bool
    {
        return $this->type === 'link';
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? str($this->type)->headline()->toString();
    }
}
