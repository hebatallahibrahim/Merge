<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Contract\Models\Contract;
use App\Domain\Donation\Models\Donation;
use App\Domain\Donation\Support\TestGift;
use App\Domain\Engineering\Actions\ApproveEngineeringStage;
use App\Domain\Engineering\Models\ProjectEngineeringStage;
use App\Domain\Implementer\Models\ImplementerAgreement;
use App\Domain\Project\Models\LocationRequest;
use App\Domain\Project\Models\Project;
use App\Domain\Project\Models\ProjectIssue;
use App\Domain\Project\States\Cancelled;
use App\Domain\Project\States\CountryAssigned;
use App\Domain\Project\States\ImplementerAssigned;
use App\Domain\Project\States\Inauguration;
use App\Domain\Project\States\ProjectState;
use App\Enums\StaffPermission;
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
                ->title('Gift Not Recognised')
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
                // Donor Care tells the donor when a well is dropped; the
                // location and the completion get a message of their own.
                || ($r === UserRole::DonorCare && $to instanceof Cancelled),
            $this->isTest($project),
        );

        $this->tellDonorCare($project, $to);
    }

    /**
     * The two moments Donor Care writes to the donor (the client's Donor
     * Care workflow, 28 November 2026, steps 4B and 4C): the well has a
     * location, and the well is built. Each says which email to send and
     * opens the gift, where Send Email is.
     */
    private function tellDonorCare(Project $project, ProjectState $to): void
    {
        $donation = $project->donation;

        // A well brought in from the old records has no gift to write about.
        if ($donation === null) {
            return;
        }

        $donor = $donation->donor_name ? " to {$donation->donor_name}" : '';

        [$title, $body, $icon] = match (true) {
            $to instanceof CountryAssigned => [
                "Tell the donor: location assigned for {$project->project_id}",
                'The well now has a location ('.$this->place($project)."). Send the Location Update email{$donor}.",
                'heroicon-o-map-pin',
            ],
            $to instanceof Inauguration => [
                "Tell the donor: {$project->project_id} is completed",
                "The well is built and inaugurated. Send the Project Completion Update{$donor}, with the final photos from Documents.",
                'heroicon-o-check-circle',
            ],
            default => [null, null, null],
        };

        if ($title === null) {
            return;
        }

        $this->send(
            Notification::make()
                ->title($title)
                ->body($body)
                ->icon($icon)
                ->iconColor('info')
                ->actions([$this->openDonation($donation)]),
            fn (UserRole $r): bool => $r === UserRole::DonorCare,
            $this->isTest($project),
        );
    }

    /**
     * Operations needs a detail only the donor can give (step 4A): Donor
     * Care is asked to contact them.
     */
    public function clarificationRequested(Donation $donation, User $by, string $question, ?Project $project = null): void
    {
        $this->send(
            Notification::make()
                ->title("Clarification needed: {$donation->reference}"
                    .($donation->donor_name ? " ({$donation->donor_name})" : ''))
                ->body("{$by->name} asks: ".str($question)->limit(200)
                    .($project !== null ? " About {$project->project_id}." : ''))
                ->icon('heroicon-o-question-mark-circle')
                ->iconColor('warning')
                ->actions([$this->openDonation($donation)]),
            fn (UserRole $r): bool => $r === UserRole::DonorCare,
            TestGift::isTestDonation($donation),
        );
    }

    /** Funding has crossed the threshold. It no longer holds drilling (5 November 2026). */
    public function fundedForExecution(Project $project): void
    {
        $this->send(
            Notification::make()
                ->title("{$project->project_id} is funded")
                ->body("{$project->payment_status->label()}.")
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
            // Only those ticked to sign this gate on the Staff screen.
            fn (UserRole $r, User $u): bool => ! $r->isReadOnly()
                && ! $u->isPartner()
                && (StaffPermission::forGate($stage->stage) !== null || $r->approvesEngineering())
                && $approve->mayApprove($stage, $u),
            $this->isTest($stage->project),
        );
    }

    /** A partner has handed in a stage's evidence and asks for it to be checked. */
    public function submittedForReview(ProjectEngineeringStage $stage): void
    {
        $this->send(
            Notification::make()
                ->title("For review: {$stage->stage->label()}")
                ->body("{$stage->project->project_id}: the partner has sent this stage for review.")
                ->icon('heroicon-o-inbox-arrow-down')
                ->iconColor('info')
                ->actions([$this->openProject($stage->project)]),
            fn (UserRole $r): bool => $r->approvesEngineering() || $r->managesProjects(),
            $this->isTest($stage->project),
        );
    }

    /** The partner has accepted a well's agreement. */
    public function agreementAccepted(Contract $contract): void
    {
        $this->send(
            Notification::make()
                ->title("Agreement accepted: {$contract->project->project_id}")
                ->body("{$contract->accepted_name} accepted {$contract->reference} for {$contract->implementer->name}.")
                ->icon('heroicon-o-document-check')
                ->iconColor('success')
                ->actions([$this->openProject($contract->project)]),
            fn (UserRole $r): bool => $r->managesProjects(),
            $this->isTest($contract->project),
        );
    }

    /** A partner or office chose the location from the email; the well can be contracted. */
    public function locationChosen(Project $project, LocationRequest $request): void
    {
        $place = $this->place($project);

        $this->send(
            Notification::make()
                ->title("Location chosen: {$project->project_id}")
                ->body("{$request->recipient()} chose {$place}. The well is ready to contract with a partner.")
                ->icon('heroicon-o-map-pin')
                ->iconColor('success')
                ->actions([$this->openProject($project)]),
            fn (UserRole $r): bool => $r->managesProjects(),
            $this->isTest($project),
        );
    }

    /** A well's agreement waits on the partner's acceptance. */
    public function agreementReady(Contract $contract, bool $reaccept = false): void
    {
        $this->send(
            Notification::make()
                ->title(($reaccept ? 'Agreement changed: ' : 'Agreement to accept: ').$contract->project->project_id)
                ->body($reaccept
                    ? "The terms of {$contract->reference} have changed. Please read and accept them again."
                    : "{$contract->reference} is ready for you to read and accept.")
                ->icon('heroicon-o-document-text')
                ->iconColor('warning')
                ->actions([$this->openProject($contract->project)]),
            $this->partnerOf($contract->project),
            $this->isTest($contract->project),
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
            // The partner too, since it is the one to put it right.
            fn (UserRole $r, User $u): bool => $r->managesProjects() || $r->approvesEngineering()
                || ($this->partnerOf($stage->project))($r, $u),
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

    /**
     * Something on a well is due soon or late (wms:due-alerts). It goes to
     * whoever owns that thing, or to Operations where nobody does.
     */
    public function dueAlert(Project $project, string $title, string $body, ?User $owner, bool $overdue = false): void
    {
        $this->send(
            Notification::make()
                ->title($title)
                ->body($body)
                ->icon($overdue ? 'heroicon-o-exclamation-circle' : 'heroicon-o-clock')
                ->iconColor($overdue ? 'danger' : 'warning')
                ->actions([$this->openProject($project)]),
            $owner !== null
                ? fn (UserRole $r, User $u): bool => $u->is($owner)
                : fn (UserRole $r): bool => $r === UserRole::Operations,
            $this->isTest($project),
        );
    }

    /** The day Donor Care set to contact a donor again has come (wms:due-alerts). */
    public function donorFollowUpDue(Donation $donation): void
    {
        $overdue = $donation->next_follow_up_on->isPast() && ! $donation->next_follow_up_on->isToday();

        $this->send(
            Notification::make()
                ->title(($overdue ? 'Donor follow-up overdue: ' : 'Donor follow-up today: ').$donation->reference
                    .($donation->donor_name ? " ({$donation->donor_name})" : ''))
                ->body(($donation->next_follow_up_note ?: 'Contact the donor again.')
                    .($overdue ? ' It was due on '.$donation->next_follow_up_on->format('d M Y').'.' : ''))
                ->icon('heroicon-o-calendar-days')
                ->iconColor($overdue ? 'danger' : 'warning')
                ->actions([$this->openDonation($donation)]),
            fn (UserRole $r): bool => $r === UserRole::DonorCare,
            TestGift::isTestDonation($donation),
        );
    }

    /** Someone has been made owner of an issue on a well. */
    public function issueAssigned(ProjectIssue $issue, User $owner): void
    {
        $this->send(
            Notification::make()
                ->title("Issue assigned to you: {$issue->reference}")
                ->body("{$issue->project->project_id}: ".str($issue->description)->limit(120))
                ->icon('heroicon-o-exclamation-triangle')
                ->iconColor($issue->blocks_progress ? 'danger' : 'warning')
                ->actions([$this->openProject($issue->project)]),
            fn (UserRole $r, User $u): bool => $u->is($owner),
            $this->isTest($issue->project),
        );
    }

    /** An issue has been escalated to someone. */
    public function issueEscalated(ProjectIssue $issue, User $to): void
    {
        $this->send(
            Notification::make()
                ->title("Escalated to you: {$issue->reference} (level {$issue->escalation_level})")
                ->body("{$issue->project->project_id}: ".str($issue->description)->limit(120))
                ->icon('heroicon-o-arrow-trending-up')
                ->iconColor('danger')
                ->actions([$this->openProject($issue->project)]),
            fn (UserRole $r, User $u): bool => $u->is($to),
            $this->isTest($issue->project),
        );
    }

    /** @return callable(UserRole, User): bool  The logins of the partner building the well. */
    private function partnerOf(Project $project): callable
    {
        return fn (UserRole $r, User $u): bool => $u->isPartnerFor($project);
    }

    private function isTest(?Project $project): bool
    {
        return TestGift::isTestDonation($project?->donation);
    }

    private function openProject(Project $project): Action
    {
        return $this->open(ProjectResource::getUrl('view', ['record' => $project]), 'Open project');
    }

    private function openDonation(Donation $donation): Action
    {
        return $this->open(DonationResource::getUrl('view', ['record' => $donation]), 'Open donation');
    }

    /** Village, province and country, as far as they are known. */
    private function place(Project $project): string
    {
        // The village and province are typed on a public page when chosen
        // by email, and the body is shown as HTML, so markup is taken out.
        return strip_tags(collect([$project->village, $project->region?->name, $project->country?->name])->filter()->implode(', '));
    }

    private function open(string $url, string $label): Action
    {
        return Action::make('open')->label($label)->url($url)->markAsRead();
    }
}
