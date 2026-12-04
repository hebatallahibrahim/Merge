<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Domain\Document\Models\ProjectDocument;
use App\Domain\Engineering\Actions\InitialiseEngineeringStages;
use App\Domain\Project\Models\Country;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\WellType;
use App\Enums\UserRole;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\DocumentsRelationManager;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\StageDeliverableSeeder;
use Database\Seeders\WellTypeStageSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * An uploaded file must never run as a page on this site, and every
 * response carries the browser protections (audit R-01, R-10, R-44).
 */
class UploadsAndHeadersTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([ReferenceDataSeeder::class, WellTypeStageSeeder::class, StageDeliverableSeeder::class]);
        $this->actingAs(User::factory()->create(['role' => UserRole::Operations]));
        Storage::fake('local');

        $this->project = Project::create([
            'project_id' => 'P-IH-WSH-2026-01234',
            'well_type_id' => WellType::where('slug', 'deep-water-well')->value('id'),
            'country_id' => Country::where('iso_code', 'PK')->value('id'),
            'status' => 'country_assigned',
            'payment_status' => 'not_funded',
            'entry_source' => 'gift',
        ]);
        app(InitialiseEngineeringStages::class)->handle($this->project);
    }

    private function document(string $path): ProjectDocument
    {
        return ProjectDocument::create([
            'project_id' => $this->project->id, 'title' => 'File', 'type' => 'report',
            'source' => ProjectDocument::SOURCE_UPLOAD, 'file_path' => $path, 'document_date' => today(),
        ]);
    }

    public function test_a_text_file_named_html_is_refused_on_upload(): void
    {
        // Content a type check reads as plain text, under a name a browser would run.
        $file = UploadedFile::fake()->createWithContent('poc.html', "Site notes\n<img src=x onerror=alert(1)>\n")->mimeType('text/plain');

        Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $this->project, 'pageClass' => ViewProject::class])
            ->callAction(TestAction::make('create')->table(), [
                'title' => 'Report', 'type' => 'report', 'source' => ProjectDocument::SOURCE_UPLOAD, 'file_path' => $file,
            ])
            ->assertHasFormErrors(['file_path']);

        $this->assertSame(0, ProjectDocument::count());
    }

    public function test_a_stored_html_file_is_downloaded_never_shown(): void
    {
        Storage::disk('local')->put('project-documents/old.html', '<script>alert(1)</script>');

        $response = $this->get($this->document('project-documents/old.html')->openUrl())->assertOk();

        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_a_pdf_still_opens_in_the_browser(): void
    {
        Storage::disk('local')->put('project-documents/permit.pdf', '%PDF-1.4');

        $response = $this->get($this->document('project-documents/permit.pdf')->openUrl())->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_responses_carry_the_security_headers(): void
    {
        auth()->logout();

        $this->get('https://localhost/wells/login')
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000')
            ->assertHeaderMissing('X-Powered-By');
    }
}
