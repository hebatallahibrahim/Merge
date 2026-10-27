<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Support\TestGift;
use App\Domain\Engineering\Actions\ApproveEngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Implementer\Models\ImplementerAgreement;
use App\Domain\Project\Models\Project;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\Closed;
use App\Domain\Project\States\ImplementerAssigned;
use App\Domain\Project\States\ProjectState;
use App\Enums\UserRole;
use App\Filament\Resources\Donations\DonationResource;
use App\Filament\Resources\Implementers\ImplementerResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Throwable;

/**
 * Tells the team when something happens that someone has to act on.
 *
 * Notifications land in the bell and on the dashboard, addressed by
 * role: whoever does the next step hears about it. The person who
 * caused the event already knows, so they are left out.
 *
 * A notification is a courtesy, never part of the work, so a failure
 * here is logged and swallowed rather than undoing what was done.
 */
final readonly class TeamNotifier
{
    /** @param  Collection<int, Project>  $projects */
    public function giftReceived(Donation $donation, Collection $projects): void
    {
        $count = $projects->count();
        $waiting = $projects->whereNull('country_id')->count();

        $body = match (true) {
            $count === 0 => 'Recorded only: this item does not open a project.',
            $waiting > 0 => "{$count} project(s) opened, waiting for a country.",
            default => "{$count} project(s) opened in {$projects->first()->country?->name}.",
        };

        $this->send(
            Notification::make()
                ->title("New gift {$donation->reference}"
                    .($donation->donor_name ? " from {$donation->donor_name}" : ''))
                ->body($body)
                ->icon('heroicon-o-gift')
                ->iconColor('success')
                ->actions([$this->open(DonationResource::getUrl('index'), 'View donations')]),
            fn (UserRole $r): bool => $r->managesProjects() || $r === UserRole::DonorCare,
            TestGift::isTestDonation($donation),
        );
    }

    /**
     * A gift whose item is not in Form items opens nothing, so without
     * this nobody would know it arrived.
     */
    public function giftNotMatched(?string $designation, ?string $donor, ?float $amount): void
    {
        $this->send(
            Notification::make()
                ->title('Gift not recognised')
                ->body('"'.($designation ?? 'no item name').'"'
                    .($donor ? " from {$donor}" : '')
                    .($amount ? ', $'.number_format($amount, 2) : '')
                    .' matches no Form item, so no project was opened. Add the item with this exact name, then enter the gift by hand.')
                ->icon('heroicon-o-exclamation-triangle')
                ->iconColor('danger'),
            fn (UserRole $r): bool => $r->managesProjects(),
        );
    }

    public function stageChanged(Project $project, ?ProjectState $from, ProjectState $to): void
    {
        // Contract partner moves through Partner Assigned and on to
        // Contracted in one click; one message for that click is enough.
        if ($to instanceof ImplementerAssigned) {
            return;
        }

        $this->send(
            Notification::make()
                ->title("{$project->project_id}: {$to->label()}")
                ->body($from !== null ? "Moved from {$from->label()}." : null)
                ->icon('heroicon-o-arrow-right-circle')
                ->iconColor($to->color())
                ->actions([$this->openProject($project)]),
            fn (UserRole $r): bool => $r->managesProjects()
                // Donor Care tells the donor when a well is finished or dropped.
                || ($r === UserRole::DonorCare && ($to instanceof Closed || $to instanceof Cancelled)),
            $this->isTest($project),
        );
    }

    /** Funding has crossed the execution threshold, so drilling can start. */
    public function fundedForExecution(Project $project): void
    {
        $this->send(
            Notification::make()
                ->title("{$project->project_id} is funded")
                ->body("{$project->payment_status->label()}. Drilling can start once the feasibility and permits approvals are signed.")
                ->icon('heroicon-o-banknotes')
                ->iconColor('success')
                ->actions([$this->openProject($project)]),
            fn (UserRole $r): bool => $r->managesProjects() || $r->managesPayments(),
            $this->isTest($project),
        );
    }

    /** An approval gate has everything it needs and waits on a signature. */
    public function readyForApproval(ProjectEngineeringStage $stage): void
    {
        $approve = app(ApproveEngineeringStage::class);

        $this->send(
            Notification::make()
                ->title("Approval needed: {$stage->stage->label()}")
                ->body("{$stage->project->project_id} has everything this gate asks for.")
                ->icon('heroicon-o-check-badge')
                ->iconColor('warning')
                ->actions([$this->openProject($stage->project)]),
            // Only those who can actually sign this gate (config/wms.php).
            fn (UserRole $r, User $u): bool => ! $r->isReadOnly()
                && ($r->approvesEngineering() || in_array($r, config('wms.gate_approvers.'.$stage->stage->value, []), true))
                && $approve->mayApprove($stage, $u),
            $this->isTest($stage->project),
        );
    }

    public function stageRejected(ProjectEngineeringStage $stage, string $reason): void
    {
        $this->send(
            Notification::make()
                ->title("Rejected: {$stage->stage->label()}")
                ->body("{$stage->project->project_id}: {$reason}")
                ->icon('heroicon-o-x-circle')
                ->iconColor('danger')
                ->actions([$this->openProject($stage->project)]),
            fn (UserRole $r): bool => $r->managesProjects() || $r->approvesEngineering(),
            $this->isTest($stage->project),
        );
    }

    /** Two months before an agreement ends: it needs renewing in time. */
    public function agreementNeedsRenewal(ImplementerAgreement $agreement): void
    {
        $partner = $agreement->implementer;
        $days = (int) today()->diffInDays($agreement->valid_to);

        $this->send(
            Notification::make()
                ->title("Agreement {$agreement->code} needs renewing")
                ->body("{$partner->name}'s agreement".($agreement->title ? " ({$agreement->title})" : '')
                    ." ends on {$agreement->valid_to->format('d M Y')}, in {$days} days. "
                    .'Its rates stop applying to new contracts after that.')
                ->icon('heroicon-o-document-text')
                ->iconColor('warning')
                ->actions([$this->open(ImplementerResource::getUrl('edit', ['record' => $partner]), 'Open partner')]),
            fn (UserRole $r): bool => $r->managesRates() || $r->managesProjects(),
        );
    }

    /**
     * @param  callable(UserRole, User): bool  $isFor
     * @param  bool  $isTest  A test gift (Donations > Test donation). Marked as such for
     *                        the team, and sent to the person running the test too,
     *                        since watching it arrive is the point.
     */
    private function send(Notification $notification, callable $isFor, bool $isTest = false): void
    {
        try {
            if ($isTest) {
                $notification->title('TEST · '.$notification->getTitle());
            }

            $recipients = User::query()
                ->when(! $isTest, fn ($q) => $q->whereKeyNot(Auth::id() ?? 0))
                ->get()
                ->filter(fn (User $u): bool => $u->role !== null && $isFor($u->role, $u));

            // Written straight away rather than through sendToDatabase(),
            // which queues: on hosting with no queue worker running, a
            // queued notification would never reach the bell.
            foreach ($recipients as $user) {
                $user->notifyNow($notification->toDatabase());
            }

            // The bell polls, so others see it within seconds. Whoever is
            // on screen right now and among the recipients (a test gift)
            // sees it at once: the bell listens for this event.
            if ($recipients->contains(fn (User $u): bool => $u->is(Auth::user()))) {
                Livewire::current()?->dispatch('databaseNotificationsSent');
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function isTest(?Project $project): bool
    {
        return TestGift::isTestDonation($project?->donation);
    }

    private function openProject(Project $project): Action
    {
        return $this->open(ProjectResource::getUrl('view', ['record' => $project]), 'Open project');
    }

    private function open(string $url, string $label): Action
    {
        return Action::make('open')->label($label)->url($url)->markAsRead();
    }
}
