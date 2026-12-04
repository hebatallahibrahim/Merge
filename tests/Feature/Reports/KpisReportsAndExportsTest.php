<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Engineering\Actions\SaveFieldForm;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Project\Actions\AdvanceProjectStage;
use App\Domain\Project\Actions\CloseProject;
use App\Domain\Project\Actions\RaiseProjectIssue;
use App\Domain\Project\Actions\RecordFollowUp;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\StageDuration;
use App\Domain\Project\Models\WellType;
use App\Domain\Project\States\Inauguration;
use App\Domain\Report\Actions\MarkReportSent;
use App\Domain\Report\Models\ProjectReport;
use App\Domain\Report\Support\KpiExport;
use App\Domain\Report\Support\ProjectKpis;
use App\Enums\UserRole;
use App\Filament\Pages\Performance;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\ReportsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\StageHistoryRelationManager;
use App\Filament\Widgets\ActionQueues;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * The client's nine KPIs and the action queues, the final and donor
 * reports with their due dates, printing reports and field forms, Excel
 * export, and the stage history (workbook of 19 November 2026).
 */
class KpisReportsAndExportsTest extends TestCase
{
    use RefreshDatabase;

    private User $operations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);

        $this->operations = User::factory()->create(['role' => UserRole::Operations]);
        $this->actingAs($this->operations);
    }

    private function project(string $status = 'construction', array $attributes = []): Project
    {
        $project = Project::create([
            'project_id' => 'P-IH-WSH-2026-0'.random_int(1000, 9999),
            'well_type_id' => WellType::where('slug', 'solar-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => $status,
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
            ...$attributes,
        ]);

        app(InitialiseEngineeringStages::class)->handle($project);

        return $project->refresh();
    }

    private function closedWell(bool $late = false): Project
    {
        $project = $this->project('inauguration', ['stage_target_date' => $late ? today()->subDay()->toDateString() : today()->addWeek()->toDateString()]);
        $project->engineeringStages()->update(['status' => ProjectEngineeringStage::APPROVED]);

        return app(CloseProject::class)->handle($project->refresh());
    }

    private function figure(array $figures, string $key): array
    {
        return collect($figures)->firstWhere('key', $key);
    }

    public function test_closing_records_whether_the_well_met_its_target_and_books_its_reports(): void
    {
        $onTime = $this->closedWell();
        $late = $this->closedWell(late: true);

        $this->assertTrue($onTime->closed_on_time);
        $this->assertFalse($late->closed_on_time);

        $types = $onTime->reports()->pluck('due_date', 'type')->map(fn ($d) => $d->toDateString())->all();
        $this->assertSame(today()->addDays(30)->toDateString(), $types['final']);
        $this->assertSame(today()->addDays(60)->toDateString(), $types['donor_impact']);
    }

    public function test_the_kpis_count_what_they_say(): void
    {
        $this->closedWell();
        $this->closedWell(late: true);

        $held = $this->project();
        app(RaiseProjectIssue::class)->handle($held, ['category' => 'permit', 'priority' => 'high', 'description' => 'Permit lapsed.', 'blocks_progress' => true, 'owner_id' => $this->operations->id, 'target_date' => today()->addWeek()->toDateString()]);
        $this->project(attributes: ['stage_target_date' => today()->subDays(3)->toDateString()]);

        $closed = Project::where('status', 'closed')->first();
        app(RecordFollowUp::class)->handle($closed->followUps()->first(), ['operational_status' => 'operational', 'visited_on' => today()->toDateString()]);

        $report = $closed->reports()->where('type', 'final')->first();
        app(MarkReportSent::class)->handle($report, $this->operations, 'Donor Care');

        $figures = (new ProjectKpis)->figures();

        $this->assertSame('4', $this->figure($figures, 'total')['value']);
        $this->assertSame('2', $this->figure($figures, 'completed')['value']);
        $this->assertSame('50%', $this->figure($figures, 'on_time')['value']);
        $this->assertSame('1', $this->figure($figures, 'overdue')['value']);
        $this->assertSame('1', $this->figure($figures, 'on_hold')['value']);
        $this->assertStringContainsString('Permit 1', $this->figure($figures, 'on_hold')['basis']);
        $this->assertSame('100%', $this->figure($figures, 'operational')['value']);
        $this->assertStringContainsString('reports due in the period', $this->figure($figures, 'reporting')['basis']);

        // Filters narrow every figure.
        $elsewhere = (new ProjectKpis(['country_id' => Country::where('iso_code', '!=', 'PK')->value('id')]))->figures();
        $this->assertSame('0', $this->figure($elsewhere, 'total')['value']);
    }

    public function test_each_kpi_carries_a_chart_drawn_from_the_same_wells(): void
    {
        $this->project(attributes: ['stage_target_date' => today()->subDays(3)->toDateString()]);
        $this->project('inauguration');

        $figures = (new ProjectKpis)->figures();

        foreach ($figures as $figure) {
            $this->assertArrayHasKey('chart', $figure, "{$figure['key']} has no chart");
        }

        // The status split adds up to the total, and every stage has a row.
        $total = $this->figure($figures, 'total');
        $this->assertSame((int) $total['value'], array_sum(array_column($total['chart']['parts'], 'value')));
        $this->assertCount(9, $this->figure($figures, 'by_stage')['chart']['rows']);
        $this->assertSame(1, collect($this->figure($figures, 'by_stage')['chart']['rows'])->firstWhere('label', 'Inauguration')['value'] ?? null);

        // The overdue card names how late the latest well is.
        $this->assertStringContainsString('Longest 3 days late', $this->figure($figures, 'overdue')['chart']['text']);

        // A year's period is drawn month by month.
        $this->assertCount(13, $this->figure($figures, 'completed')['chart']['bars']);
    }

    public function test_the_performance_page_draws_the_charts_and_queue_summary(): void
    {
        $this->project(attributes: ['stage_target_date' => today()->subDays(3)->toDateString()]);

        Livewire::test(Performance::class)
            ->assertSee('wms-perf__bars', escape: false)
            ->assertSee('wms-queues__summary', escape: false)
            ->assertSee('3 days late');

        Livewire::test(ActionQueues::class)
            ->assertSee('wms-queues__tile', escape: false)
            ->assertSee('#queue-overdue', escape: false);
    }

    public function test_the_queues_list_the_wells_waiting_on_someone(): void
    {
        $held = $this->project();
        app(RaiseProjectIssue::class)->handle($held, ['category' => 'funding', 'priority' => 'high', 'description' => 'Gift bounced.', 'blocks_progress' => true, 'owner_id' => $this->operations->id, 'target_date' => today()->addWeek()->toDateString()]);
        $this->project('inauguration');

        $queues = (new ProjectKpis)->queues();

        $this->assertSame([$held->id], $queues['On Hold']->pluck('id')->all());
        $this->assertCount(1, $queues['Completed, not closed']);
    }

    public function test_the_performance_page_and_welcome_queues_show_for_staff_only(): void
    {
        $this->project();

        Livewire::test(Performance::class)
            ->assertSee('Total projects')
            ->assertSee('Operational wells rate')
            ->assertSee('Action queues');

        Livewire::test(ActionQueues::class)->assertSee('On Hold');

        $this->actingAs(User::factory()->create(['role' => UserRole::Partner]));
        $this->assertFalse(Performance::canAccess());
        $this->assertFalse(ActionQueues::canView());
    }

    public function test_the_excel_export_lists_each_well(): void
    {
        $project = $this->project(attributes: ['district' => 'Tharparkar']);

        $response = KpiExport::projectsDownload(Project::query());
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $path = tempnam(sys_get_temp_dir(), 'wms').'.xlsx';
        file_put_contents($path, $content);
        $sheet = IOFactory::load($path)->getActiveSheet();

        $this->assertSame('Project ID', $sheet->getCell('A1')->getValue());
        $this->assertSame($project->project_id, $sheet->getCell('A2')->getValue());
        $this->assertSame('Tharparkar', $sheet->getCell('E2')->getValue());

        @unlink($path);
    }

    public function test_reports_are_printed_from_the_record_and_marked_sent(): void
    {
        $project = $this->closedWell();
        $final = $project->reports()->where('type', 'final')->first();
        $donor = $project->reports()->where('type', 'donor_impact')->first();

        $this->get(route('reports.print', [$project, $final]))
            ->assertOk()
            ->assertSee('Final project report')
            ->assertSee($project->project_id)
            ->assertSee('Finances');

        // The donor sees the well, not the charity's internal figures.
        $this->get(route('reports.print', [$project, $donor]))
            ->assertOk()
            ->assertSee('Donor impact report')
            ->assertDontSee('Finances');

        Livewire::test(ReportsRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
            ->callTableAction('send', $donor, data: ['sent_to' => 'Donor by email'])
            ->assertHasNoTableActionErrors();

        $this->assertSame(ProjectReport::SENT, $donor->refresh()->status);

        // A partner cannot open them.
        $this->actingAs(User::factory()->create(['role' => UserRole::Partner]));
        $this->get(route('reports.print', [$project, $final]))->assertForbidden();
    }

    public function test_a_filled_field_form_prints_like_the_sheet(): void
    {
        $project = $this->project();
        $record = app(SaveFieldForm::class)->handle($project, 'E08', ['sample_id' => 'S-77', 'results' => [['parameter' => 'Iron', 'result' => '0.2']]], submit: true);

        $this->get(route('field-forms.print', $record))
            ->assertOk()
            ->assertSee('E08 · Water quality result summary')
            ->assertSee('S-77')
            ->assertSee('Iron')
            ->assertSee('Checked by');
    }

    public function test_the_stage_history_is_shown(): void
    {
        StageDuration::query()->delete();
        $project = $this->project();
        app(AdvanceProjectStage::class)->handle($project, Inauguration::class, 'Works complete.');

        Livewire::test(StageHistoryRelationManager::class, ['ownerRecord' => $project->refresh(), 'pageClass' => ViewProject::class])
            ->assertSee('Inauguration')
            ->assertSee('Works complete.')
            ->assertSee($this->operations->name);
    }
}
