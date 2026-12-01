<?php

declare(strict_types=1);

namespace App\Domain\Lifecycle\Support;

/**
 * The Main Phases of the Unified Program Lifecycle Structure, shared by
 * every Baitulmaal programme (the client's "PMS Phases" workbook, 1
 * December 2026). The values are the CRS's own (its ProjectStatus enum),
 * so a report can set wells beside orphans and other programmes.
 */
enum LifecyclePhase: string
{
    case PreApproval = 'pre_approval';
    case Planning = 'planned';
    case Ongoing = 'ongoing';
    case Completed = 'completed';
    case Closed = 'closed';
    case Archived = 'archived';
    case PostHandover = 'post_handover_follow_up';

    public function label(): string
    {
        return match ($this) {
            self::PreApproval => 'Pre-Approval',
            self::Planning => 'Planning',
            self::Ongoing => 'Ongoing',
            self::Completed => 'Completed',
            self::Closed => 'Closed',
            self::Archived => 'Archived',
            self::PostHandover => 'Post-Handover Follow-Up',
        };
    }

    /** As in the CRS, so the two read alike. */
    public function color(): string
    {
        return match ($this) {
            self::PreApproval, self::Planning => 'warning',
            self::Ongoing => 'info',
            self::Completed => 'success',
            self::Closed => 'danger',
            self::Archived => 'gray',
            self::PostHandover => 'primary',
        };
    }

    /** Position in the lifecycle, for "at or after" comparisons. */
    public function order(): int
    {
        return array_search($this, self::cases(), true);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $p): array => [$p->value => $p->label()])->all();
    }
}
