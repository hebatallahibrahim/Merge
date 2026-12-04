<?php

declare(strict_types=1);

namespace App\Filament\Resources\Projects\Pages;

use App\Domain\Contract\Actions\AcceptAgreement;
use App\Domain\Contract\Actions\UpdateAgreementTerms;
use App\Domain\Contract\Models\Contract;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\Support\NextStep;
use App\Domain\Project\Support\ProjectTimeline;
use App\Domain\Project\Support\WorkStatus;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Projects\Tables\ProjectsTable;
use App\Filament\Support\ArchiveActions;
use App\Filament\Support\DomainStep;
use App\Filament\Support\FinancialDetails;
use App\Platform\Wells\WellCrsProgramme;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Support\Collection;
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

    /** Kept in the header's More menu as well as the Next step panel. */
    private const SECONDARY = ['recordFunding', 'cancel'];

    /**
     * The page title is the project ID alone, not "View PAK-SW-2026-0002".
     */
    public function getTitle(): string
    {
        return (string) $this->getRecord()->project_id;
    }

    /**
     * Hiding the donor fields is not enough: the page carries the form's
     * data in its source. A partner's copy leaves the gift out altogether.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! (auth()->user()?->isPartner() ?? false)) {
            return $data;
        }

        return array_diff_key($data, array_flip([
            'historical_donor_name', 'dedication', 'entry_note', 'donation_id',
            'amount_received', 'payment_status', 'entry_source', 'virtuous_project_id',
            // The charity's own reasoning and who decided what.
            'cancellation_reason', 'reallocated_to_project_id', 'country_assignment_method',
            'country_assigned_by', 'implementer_assigned_by',
        ]));
    }

    /**
     * Only the More menu sits in the header. The stage move itself is the
     * Next step panel's button: showing it in both places put two
     * different-looking buttons for the same step on one screen.
     */
    /** Says plainly why nothing on the page can be changed. */
    public function getSubheading(): ?string
    {
        $project = $this->getRecord();

        if (! $project->isArchived()) {
            // Owners and next actions are the charity's own business.
            if (auth()->user()?->isPartner()) {
                return null;
            }

            $status = WorkStatus::of($project);
            $target = ProjectTimeline::targetDate($project);

            return collect([
                $status->label(),
                $target ? (ProjectTimeline::isOverdue($project) ? 'stage overdue since ' : 'stage due ').$target->format('d M Y') : null,
                $project->next_action ? "next: {$project->next_action}".($project->nextActionOwner ? " ({$project->nextActionOwner->name}".($project->next_action_due ? ", by {$project->next_action_due->format('d M Y')}" : '').')' : '') : null,
            ])->filter()->implode(' · ');
        }

        return 'Archived on '.$project->archived_at->format('d M Y')
            .($project->archivedBy ? " by {$project->archivedBy->name}" : '')
            .'. The record is locked; an Administrator can reopen it.';
    }

    private function reload(): void
    {
        $this->redirect(ProjectResource::getUrl('view', ['record' => $this->getRecord()]));
    }

    protected function getHeaderActions(): array
    {
        return [
            // Edit on the toolbar itself, not inside More, where it was hard
            // to find (26 November 2026).
            EditAction::make()->icon('heroicon-o-pencil-square'),
            // Finance edits the project's money here, not its record: the
            // Edit form is for the team that runs the well (28 November 2026).
            FinancialDetails::action(
                'financialDetails',
                'Financial Details',
                fn () => $this->getRecord(),
                fn (): bool => (auth()->user()?->can('recordPayment', $this->getRecord()) ?? false),
                fn () => $this->refreshProject(),
            ),
            ...$this->agreementActions(),
            ActionGroup::make([
                ...$this->stageActions()->filter(fn (Action $a): bool => in_array($a->getName(), self::SECONDARY, true))->values()->all(),
                // The tabs are separate components, so the page is loaded again
                // for them to lock or unlock with the record.
                ArchiveActions::archive(fn () => $this->reload()),
                ArchiveActions::reopen(fn () => $this->reload()),
            ])->label('More')->icon('heroicon-m-ellipsis-vertical')->button()->color('gray')
                // The toolbar sits at the left: opening leftwards put the
                // menu under the sidebar.
                ->dropdownPlacement('bottom-start'),
        ];
    }

    /**
     * The well's agreement (6 November 2026): the partner reads and
     * accepts it here, the team sets its terms, and both can print it.
     *
     * @return list<Action|ActionGroup>
     */
    private function agreementActions(): array
    {
        $contract = fn (): ?Contract => $this->getRecord()->contract;

        return [
            Action::make('acceptAgreement')
                ->label('Accept Agreement')
                ->icon('heroicon-o-document-check')
                ->color('primary')
                ->visible(fn (): bool => $contract() !== null && ! $contract()->isAccepted()
                    && (auth()->user()?->can('acceptAgreement', $this->getRecord()) ?? false))
                ->modalHeading(fn (): string => 'Agreement '.$contract()?->reference)
                ->modalDescription(fn (): string => $contract()?->missingTerms() === []
                    ? 'Read the full agreement before accepting. Accepting records your name, the time and your login.'
                    : 'The charity has not finished the terms yet. Still missing: '.implode(', ', $contract()?->missingTerms() ?? []).'.')
                ->modalContent(fn (): ViewContract => view('filament.projects.agreement-summary', ['contract' => $contract()]))
                ->modalSubmitActionLabel('Accept')
                // Terms not finished: the partner may read what there is,
                // but there is nothing to accept yet (QA filled the form in
                // only to be refused on submit).
                ->modalSubmitAction(fn (Action $action): Action|false => $contract()?->missingTerms() === [] ? $action : false)
                ->schema(fn (): array => $contract()?->missingTerms() !== [] ? [] : [
                    Checkbox::make('read')
                        ->label('I have read the agreement and accept its terms on behalf of the partner.')
                        ->accepted()
                        ->required(),
                    TextInput::make('name')
                        ->label('Your Full Name')
                        ->default(fn (): ?string => auth()->user()?->name)
                        ->required()
                        ->maxLength(255),
                ])
                ->action(function (array $data) use ($contract): void {
                    if (! DomainStep::attempt(fn () => app(AcceptAgreement::class)->handle(
                        $contract(), auth()->user(), (string) $data['name'], request()->ip(),
                    ))) {
                        return;
                    }

                    Notification::make()->success()->title('Agreement Accepted')->send();
                    $this->refreshProject();
                }),

            ActionGroup::make([
                Action::make('printAgreement')
                    ->label('Print Agreement')
                    ->icon('heroicon-o-printer')
                    ->visible(fn (): bool => auth()->user()?->can('viewAgreement', $this->getRecord()) ?? false)
                    ->url(fn (): ?string => $contract() ? route('agreements.print', $contract()) : null)
                    ->openUrlInNewTab(),

                // The partner's annual agreement this one falls under
                // (3 December 2026). Staff only, as the partner's tab is.
                Action::make('annualAgreement')
                    ->label(fn (): string => 'Annual agreement '.($contract()?->annualAgreement()?->code ?? ''))
                    ->icon('heroicon-o-calendar-days')
                    ->visible(fn (): bool => ! (auth()->user()?->isPartner() ?? true)
                        && $contract()?->annualAgreement() !== null)
                    ->url(fn (): ?string => ($annual = $contract()?->annualAgreement()) ? route('partner-agreements.print', $annual) : null)
                    ->openUrlInNewTab(),

                Action::make('editAgreement')
                    ->label('Edit Terms')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (): bool => auth()->user()?->can('manageLifecycle', $this->getRecord()) ?? false)
                    ->modalDescription(fn (): string => $contract()?->isAccepted()
                        ? 'The partner has accepted these terms. Changing any of them withdraws that acceptance, and the partner is asked to accept again.'
                        : 'The partner is asked to accept once specifications, start and end date are all set.')
                    ->fillForm(fn (): array => $contract()?->only([
                        'project_title', 'specifications', 'plaque_details', 'starts_on', 'ends_on', 'contracted_price',
                    ]) ?? [])
                    ->schema([
                        TextInput::make('project_title')->maxLength(255),
                        Textarea::make('specifications')->rows(5)->required(),
                        Textarea::make('plaque_details')->label('Plaque Details')->rows(2),
                        DatePicker::make('starts_on')->label('Work Starts')->required(),
                        DatePicker::make('ends_on')->label('Work Ends')->required()->afterOrEqual('starts_on'),
                        TextInput::make('contracted_price')
                            ->label('Price')
                            ->numeric()->minValue(1)->required()
                            ->prefix(fn (): string => $contract()?->currency ?? 'USD')
                            ->helperText('Fixed at signing from the agreed rate. Change it only by agreement with the partner.'),
                    ])
                    ->action(function (array $data) use ($contract): void {
                        if (! DomainStep::attempt(fn () => app(UpdateAgreementTerms::class)->handle($contract(), $data))) {
                            return;
                        }

                        Notification::make()->success()->title('Agreement Saved')->send();
                        $this->refreshProject();
                    }),
            ])
                ->label('Agreement')
                ->icon('heroicon-o-document-text')
                ->button()
                ->color('gray')
                ->visible(fn (): bool => $contract() !== null),
        ];
    }

    /**
     * Registers the stage moves left out of the header, so the Next step
     * panel can still mount them by name with all their rules.
     */
    public function cacheInteractsWithHeaderActions(): void
    {
        parent::cacheInteractsWithHeaderActions();

        $this->stageActions()
            ->reject(fn (Action $a): bool => in_array($a->getName(), self::SECONDARY, true))
            ->each(fn (Action $a) => $this->cacheAction($a));
    }

    /** @return Collection<int, Action> */
    private function stageActions(): Collection
    {
        return collect(ProjectsTable::stageActions())
            ->map(fn (Action $action): Action => $action->after(fn () => $this->refreshProject()));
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
            // The CRS programme this well belongs to (merge day 4). Internal,
            // so partners don't see it.
            View::make('platform.well-crs-programme')
                ->visible(fn (): bool => $this->getRecord()->crsProgramme !== null && ! auth()->user()?->isPartner())
                ->viewData(fn (): array => WellCrsProgramme::for($this->getRecord())),
            // One folding panel for the record, open on arrival, with the
            // tabs straight under it (client, "WMS UI edits", 28 November 2026).
            Section::make('Project Information')
                ->icon('heroicon-o-square-3-stack-3d')
                ->collapsible()
                ->extraAttributes(['class' => 'wms-project-information'])
                ->schema([$this->getFormContentComponent()]),
            $this->getRelationManagersContentComponent(),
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
