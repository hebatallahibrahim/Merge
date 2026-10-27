<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Pages;

use App\Domain\Project\States\Cancelled;
use App\Domain\Project\Support\NextStep;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\Tables\ProjectsTable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Livewire\Attributes\On;
use Throwable;

/**
 * Everything about one well in one place: where it is in its journey,
 * what is holding it up, and the button that moves it on.
 *
 * The stage actions are the same ones the Projects list offers, so the
 * rules and windows are identical wherever they are used from.
 */
class ViewProject extends ViewRecord
{
    protected static string $resource = ProjectResource::class;

    /** Run from the Next step panel; never shown in the header themselves. */
    private const SECONDARY = ['recordFunding', 'cancel'];

    protected function getHeaderActions(): array
    {
        $actions = collect(ProjectsTable::stageActions())
            ->map(fn (Action $action): Action => $action->after(fn () => $this->refreshProject()));

        return [
            ...$actions->reject(fn (Action $a): bool => in_array($a->getName(), self::SECONDARY, true))->values()->all(),
            ActionGroup::make([
                ...$actions->filter(fn (Action $a): bool => in_array($a->getName(), self::SECONDARY, true))->values()->all(),
                EditAction::make(),
            ])->label('More')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray'),
        ];
    }

    public function content(Schema $schema): Schema
    {
        $content = parent::content($schema);

        return $content->components([
            View::make('filament.projects.next-step')
                ->viewData(function (): array {
                    $step = NextStep::for($this->getRecord());

                    return [
                        'step' => $step,
                        'milestone' => NextStep::milestone($this->getRecord()),
                        'cancelled' => $this->getRecord()->status instanceof Cancelled,
                        'canRunAction' => $this->canRun($step->action),
                    ];
                }),
            ...$content->getComponents(),
        ]);
    }

    /**
     * Whether the Next step button would do anything for this user.
     *
     * The page's own action carries the role and stage rules, so asking
     * it keeps the panel from offering a Viewer (or Finance, for a stage
     * move) a button that silently does nothing when clicked.
     */
    private function canRun(?string $action): bool
    {
        if ($action === null) {
            return false;
        }

        try {
            return $this->getAction($action, isMounting: false)?->isVisible() ?? false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Approvals and deliverables are taken in the Engineering tab, a
     * separate component, which announces them so this page can show the
     * new state straight away.
     */
    #[On('project-updated')]
    public function refreshProject(): void
    {
        $this->getRecord()->refresh();
        $this->fillForm();
    }
}
