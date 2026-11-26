<?php

namespace App\Crs\Livewire;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Filament\Resources\ProjectResource\Infolists\ProjectInfolist;
use App\Crs\Helpers\CountryHelper;
use App\Crs\Models\Project;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Concerns\InteractsWithInfolists;
use Filament\Infolists\Contracts\HasInfolists;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Livewire\Partials\PartialsComponentHook;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ProgramWindowCard extends Component implements HasSchemas, HasActions
{
    use InteractsWithSchemas;
    use RestrictsFileUploadsToSchemaComponents;
    use InteractsWithActions;


    #[Locked]
    public int $programId;

    #[Locked]
    public string $windowId;

    #[Locked]
    public int $index = 0;

    #[Locked]
    public int $total = 1;

    public string $activeTab = 'overview'; // 'overview' | 'discussion'

    public bool $showDiscussion = false;

    public ?int $focusCommentId = null;
    public int $commentCount = 0;

    #[Locked]
    public bool $detailsLoaded = false;

    public ?Project $record = null;

    public function mount(
        int $programId,
        string $windowId,
        int $index = 0,
        int $total = 1,
        ?int $focusCommentId = null,
        string $initialTab = 'overview',
    ): void {
        $this->programId = $programId;
        $this->windowId = $windowId;
        $this->index = $index;
        $this->total = $total;
        $this->focusCommentId = $focusCommentId;
        $this->activeTab = in_array($initialTab, ['overview', 'discussion'], true) ? $initialTab : 'overview';
        $this->showDiscussion = ($this->activeTab === 'discussion');

        // Authorize the window before returning its title to the browser.
        $this->record = Project::query()->findOrFail($programId);
        abort_unless(auth()->user()?->can('View:Project', $this->record), 403);
    }

    public function loadDetails(): void
    {
        if ($this->detailsLoaded) {
            $this->skipRender();

            return;
        }

        $this->commentCount = $this->countComments();
        $this->detailsLoaded = true;
    }

    public function switchToDiscussion(?int $focusCommentId = null): void
    {
        $this->activeTab = 'discussion';
        $this->showDiscussion = true;
        if ($focusCommentId !== null) {
            $this->focusCommentId = $focusCommentId;
        }
    }

    public function switchToOverview(): void
    {
        $this->focusCommentId = null;
        $this->activeTab = 'overview';
        $this->showDiscussion = false;
    }

    public function projectInfolist(Schema $schema): Schema
    {
        $this->record?->loadMissing([
            'category',
            'subCategory',
            'childCategory',
            'partner',
            'goals',
            'beneficiaryTypes',
        ]);

        return ProjectInfolist::configure($schema->record($this->record));
    }


    private function countComments(): int
    {
        return $this->record?->comments()->count() ?? 0;
    }

    public function refreshCommentCount(): void
    {
        $count = $this->countComments();
        $partials = app(PartialsComponentHook::class);

        if ($count === $this->commentCount) {
            $partials->skipPartialRender($this);

            return;
        }

        $this->commentCount = $count;

        $partials->renderPartial($this, fn (): array => [
            'program-comment-count' => view('crs.livewire.partials.program-comment-count', ['count' => $this->commentCount]),
        ]);
    }

    #[On('program-comments-changed')]
    public function onCommentsChanged(int $programId): void
    {
        if ($this->detailsLoaded && $programId === $this->programId) {
            $this->refreshCommentCount();
        }
    }
    public function render()
    {
        return view('crs.livewire.program-view-window-card');
    }
}
