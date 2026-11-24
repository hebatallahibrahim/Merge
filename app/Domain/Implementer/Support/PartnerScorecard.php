<?php

declare(strict_types=1);

namespace App\Domain\Implementer\Support;

use App\Domain\Engineering\Models\FieldFormRecord;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Implementer\Models\Implementer;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectFollowUp;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Project\Support\ProjectTimeline;

/**
 * Evidence on how a partner performs (the client's workbook of 19
 * November 2026, "Partner/contractor performance": delays, quality
 * issues, documentation compliance and operational well outcomes).
 *
 * Indicators only, each with the count it is worked out from: the
 * workbook asks to "avoid rankings until data quality is reliable", so
 * partners are not compared or scored against each other here.
 */
final class PartnerScorecard
{
    /**
     * @return list<array{label: string, value: string, basis: string}>
     */
    public static function for(Implementer $partner): array
    {
        $projects = Project::where('implementer_id', $partner->getKey())->get();
        $ids = $projects->pluck('id');
        $active = $projects->filter(fn (Project $p): bool => ! $p->status->isTerminal());
        $closed = $projects->filter(fn (Project $p): bool => $p->status::getMorphClass() === 'closed');

        $late = $active->filter(fn (Project $p): bool => ProjectTimeline::isOverdue($p));

        $delayIssues = ProjectIssue::whereIn('project_id', $ids)->where('category', 'partner_delay')->count();
        $qualityIssues = ProjectIssue::whereIn('project_id', $ids)
            ->whereIn('category', ['technical_failure', 'water_quality', 'construction'])->count();

        $stagesReviewed = ProjectEngineeringStage::whereIn('project_id', $ids)
            ->whereIn('status', [ProjectEngineeringStage::APPROVED, ProjectEngineeringStage::REJECTED])->count();
        $stagesRejected = ProjectEngineeringStage::whereIn('project_id', $ids)
            ->where(fn ($q) => $q->where('status', ProjectEngineeringStage::REJECTED)->orWhereNotNull('rejection_reason'))->count();

        $formsChecked = FieldFormRecord::whereIn('project_id', $ids)
            ->whereIn('status', [FieldFormRecord::CHECKED, FieldFormRecord::RETURNED])->count();
        $formsReturned = FieldFormRecord::whereIn('project_id', $ids)->where('status', FieldFormRecord::RETURNED)->count();

        $assessed = ProjectFollowUp::whereIn('project_id', $ids)->whereNotNull('operational_status')
            ->where('operational_status', '!=', 'no_response')->count();
        $operational = ProjectFollowUp::whereIn('project_id', $ids)->where('operational_status', 'operational')->count();

        return [
            ['label' => 'Wells', 'value' => (string) $projects->count(), 'basis' => "{$active->count()} active, {$closed->count()} closed"],
            ['label' => 'Active wells past their stage target', 'value' => (string) $late->count(), 'basis' => "of {$active->count()} active"],
            ['label' => 'Delay issues raised', 'value' => (string) $delayIssues, 'basis' => 'partner or contractor delay, on the issues register'],
            ['label' => 'Quality issues raised', 'value' => (string) $qualityIssues, 'basis' => 'technical failure, water quality or construction'],
            ['label' => 'Engineering stages rejected', 'value' => self::share($stagesRejected, $stagesReviewed), 'basis' => "{$stagesRejected} of {$stagesReviewed} reviewed"],
            ['label' => 'Field forms sent back', 'value' => self::share($formsReturned, $formsChecked), 'basis' => "{$formsReturned} of {$formsChecked} checked"],
            ['label' => 'Wells operational at follow-up', 'value' => self::share($operational, $assessed), 'basis' => "{$operational} of {$assessed} visits that assessed the well"],
        ];
    }

    private static function share(int $part, int $whole): string
    {
        return $whole === 0 ? '—' : round($part / $whole * 100).'%';
    }
}
