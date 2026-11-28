<?php

declare(strict_types=1);

namespace Tests\Feature\Crs;

use App\Crs\Models\CommentAttachment;
use App\Crs\Models\ProgramComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The CRS opens PDF and Excel discussion attachments in the browser
 * (CRS commits of 28 November 2026). Its routes are kept by hand in
 * routes/crs.php, so this checks they reach the ported controller.
 */
class CommentAttachmentPreviewTest extends TestCase
{
    use RefreshDatabase;

    private CommentAttachment $attachment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $comment = (new ProgramComment)->forceFill(['id' => 50]);
        $this->attachment = (new CommentAttachment)->forceFill(['id' => 10, 'comment_id' => 50, 'disk' => 'local']);
        Route::bind('comment', fn () => $comment);
        Route::bind('attachment', fn () => $this->attachment);
        Storage::fake('local');

        // Who may read a programme's discussion is the CRS policy's business.
        Gate::before(fn (): bool => true);
    }

    private function crsUser(): User
    {
        Role::findOrCreate('programs_operation', 'web');
        $user = User::factory()->create(['role' => null]);
        $user->assignRole('programs_operation');

        return $user;
    }

    public function test_an_excel_attachment_opens_in_the_crs_viewer(): void
    {
        Storage::disk('local')->put('report.xlsx', 'File content from protected storage');
        $this->attachment->fill([
            'path' => 'report.xlsx', 'original_name' => 'report.xlsx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);

        $this->assertStringStartsWith(url('/crs/program-comments/50/attachments/10'), $this->attachment->viewerUrl(1));

        $this->actingAs($this->crsUser())
            ->get($this->attachment->viewerUrl(1))
            ->assertOk()
            ->assertSee('Download Excel')
            ->assertSee('data-workbook-url="'.$this->attachment->downloadUrl().'"', false)
            ->assertDontSee('File content from protected storage');
    }

    public function test_a_pdf_attachment_is_served_inline(): void
    {
        Storage::disk('local')->put('test.pdf', '%PDF-1.4');
        $this->attachment->fill(['path' => 'test.pdf', 'original_name' => 'Field report.pdf', 'mime_type' => 'application/pdf']);

        $this->actingAs($this->crsUser())
            ->get($this->attachment->previewUrl())
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_a_wells_only_account_cannot_open_a_preview(): void
    {
        $this->attachment->fill(['path' => 'test.pdf', 'original_name' => 'a.pdf', 'mime_type' => 'application/pdf']);

        $this->actingAs(User::factory()->create())
            ->get($this->attachment->previewUrl())
            ->assertForbidden();
    }
}
