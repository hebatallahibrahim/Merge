<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Engineering\Models\WellTypeStage;
use App\Domain\Payment\Support\ProjectFinances;
use App\Domain\Project\Models\Project;
use App\Domain\Report\Models\ProjectReport;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * A well's final project report or donor impact report, made from the
 * record and laid out to print or save as PDF from the browser (as the
 * agreement is). The donor report leaves out the internal figures:
 * finance, issues and change requests are for the final report only.
 */
class PrintProjectReportController extends Controller
{
    public function __invoke(Project $project, ProjectReport $report): View
    {
        abort_unless($report->project_id === $project->getKey(), 404);
        Gate::authorize('view', $project);
        abort_if(auth()->user()?->isPartner(), 403);

        $project->loadMissing(['country', 'region', 'wellType', 'implementer', 'donation', 'projectOwner', 'engineer']);
        $isFinal = $report->type !== ProjectReport::DONOR_IMPACT;

        return view('reports.print', [
            'project' => $project,
            'report' => $report,
            'isFinal' => $isFinal,
            'stages' => $project->engineeringStages()
                ->where('requirement', '!=', WellTypeStage::NOT_APPLICABLE)
                ->orderBy('sequence')
                ->get(),
            'photos' => ProjectDocument::where('project_id', $project->getKey())->where('type', 'photo')->latest('id')->limit(12)->get(),
            'beneficiaries' => self::answer($project, 'Beneficiaries'),
            'finances' => $isFinal ? ProjectFinances::of($project) : null,
            'reconciliation' => $isFinal ? $project->reconciliations()->first() : null,
            'issues' => $isFinal ? $project->issues()->orderBy('id')->get() : collect(),
            'changes' => $isFinal ? $project->technicalChanges()->where('status', 'approved')->orderBy('id')->get() : collect(),
            'followUps' => $project->followUps()->whereNotNull('operational_status')->get(),
        ]);
    }

    /** A written answer handed in on the project's stages, by item name. */
    private static function answer(Project $project, string $item): ?string
    {
        return $project->engineeringStages()->get()
            ->flatMap(fn (ProjectEngineeringStage $s) => $s->submissions()->with('definition')->get())
            ->first(fn ($sub) => $sub->definition?->name === $item && isset($sub->metadata['text']))
            ?->metadata['text'];
    }
}
