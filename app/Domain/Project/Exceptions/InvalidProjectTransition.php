<?php

declare(strict_types=1);

namespace App\Domain\Project\Exceptions;

use DomainException;

final class InvalidProjectTransition extends DomainException
{
    public static function locationRequired(): self
    {
        return new self('A project cannot be assigned until its country has been resolved.');
    }

    public static function notActiveInCountry(string $implementer, string $country): self
    {
        return new self("{$implementer} is not registered to work in {$country}.");
    }

    public static function noPriceAgreement(string $implementer, string $type): self
    {
        return new self("{$implementer} has no agreement in force covering {$type} at this location.");
    }

    /**
     * The state machine's own error names classes and config methods,
     * which means nothing to the team, so the move is restated in stage
     * names.
     */
    public static function notAllowed(string $from, string $to): self
    {
        return $from === $to
            ? new self("This project is already at {$from}.")
            : new self("A project at {$from} cannot move to {$to}.");
    }

    /**
     * Gifts for items that cover several well types arrive with none, so
     * there is no agreed rate to look up until someone picks the type.
     */
    public static function wellTypeRequired(): self
    {
        return new self('This project has no well type yet, so there is no agreed rate to use. Set the well type, or type in the contract price.');
    }

    public static function implementerInactive(string $implementer): self
    {
        return new self("{$implementer} is marked inactive and cannot be given new contracts.");
    }

    public static function cannotReallocateTo(string $reason): self
    {
        return new self("The funds cannot be moved there: {$reason}.");
    }

    public static function fundingMustBePositive(): self
    {
        return new self('The amount received must be more than zero. Corrections and refunds are recorded on the Payments tab.');
    }

    /**
     * Names the gates still open, so whoever reads it knows which tab to
     * go to rather than hunting through sixteen stages.
     *
     * @param  array<int, string>  $gates
     */
    public static function gatesOutstanding(string $step, array $gates): self
    {
        return new self("{$step} needs these engineering approvals first: ".implode(', ', $gates).'.');
    }

    public static function notAuthorisedForGate(string $gate): self
    {
        return new self("Your role cannot sign off {$gate}.");
    }

    /**
     * Worded as a reminder rather than a refusal: these stages happen
     * outside the system, so the likely cause is that nobody noted them.
     */
    public static function outcomesUnrecorded(string $stages): self
    {
        return new self(
            "Not yet recorded: {$stages}. Mark these as done before closing the project."
        );
    }

    public static function deliverableWrongStage(): self
    {
        return new self('That deliverable belongs to a different stage.');
    }

    /** @param  array<int, string>  $bad */
    public static function deliverableInvalid(array $bad = []): self
    {
        return $bad === []
            ? new self('Add at least one new link or file.')
            : new self('These are not links: '.implode(', ', $bad).'.');
    }

    /** @param  array<int, string>  $missing  e.g. "Drilling photographs (2 of 6)" */
    public static function deliverablesOutstanding(string $stage, array $missing): self
    {
        return new self("{$stage} is still missing: ".implode('; ', $missing).'. Add them with "Add Deliverable".');
    }

    public static function answerRequired(): self
    {
        return new self('Write the answer before saving.');
    }

    public static function projectFinished(): self
    {
        return new self('This project is closed or cancelled, so its stages can no longer change.');
    }

    public static function stageSettled(string $stage): self
    {
        return new self("{$stage} is already approved or not applicable, so what it asks for can no longer change.");
    }

    public static function alreadyArchived(): self
    {
        return new self('This project is already archived.');
    }

    public static function archiveNeedsClosure(string $stage): self
    {
        return new self("Only a closed or cancelled project can be archived. This one is at {$stage}.");
    }

    /** @param  list<string>  $gaps */
    public static function archiveIncomplete(array $gaps): self
    {
        return new self('The record is not complete: '.implode('; ', $gaps).'. Complete it, or write the exception that allows archiving without it.');
    }

    public static function projectArchived(): self
    {
        return new self('This project is archived, so its record can no longer change. An Administrator can reopen it.');
    }

    public static function notArchived(): self
    {
        return new self('This project is not archived, so there is nothing to reopen.');
    }

    public static function notAuthorisedToReopen(): self
    {
        return new self('You are not authorised to reopen an archived project.');
    }

    public static function reopenReasonRequired(): self
    {
        return new self('Say why the archived record has to be reopened.');
    }

    public static function notAuthorisedForReport(): self
    {
        return new self('Only Donor Care or Operations can mark a report as sent.');
    }

    public static function reportAlreadySent(string $report): self
    {
        return new self("This {$report} has already been sent.");
    }

    public static function followUpIncomplete(): self
    {
        return new self('Say whether the well was found operational.');
    }

    public static function repairActionRequired(): self
    {
        return new self('A well that does not fully work needs the repair action written down.');
    }

    public static function changeAlreadyDecided(string $change): self
    {
        return new self("{$change} has already been decided.");
    }

    public static function notAuthorisedForChange(string $type): self
    {
        return new self("You are not authorised to decide a {$type} change.");
    }

    public static function correctionBelowZero(): self
    {
        return new self('That would take the funds received below zero.');
    }

    public static function notAuthorisedForFinance(): self
    {
        return new self('Only Finance can approve a budget or reconcile a project.');
    }

    public static function reconciliationNeedsExplanation(): self
    {
        return new self('The figures do not balance, or spending is beyond the budget: say why in the Reconciliation Notes before submitting.');
    }

    public static function approvalDateInFuture(): self
    {
        return new self('The budget approval date cannot be later than today.');
    }

    public static function reconciliationAlreadyOpen(): self
    {
        return new self('A reconciliation of this well is already in progress or waiting for approval.');
    }

    public static function reconciliationNotAt(string $stage): self
    {
        return new self("This can only be done while the reconciliation is {$stage}.");
    }

    public static function reconciliationNeedsSecondPerson(): self
    {
        return new self('The reconciliation is approved by someone other than the person who prepared it.');
    }

    public static function adjustmentIncomplete(): self
    {
        return new self('Choose Correction or Refund, and give the adjustment amount and the reason.');
    }

    public static function projectOnHold(string $issues): self
    {
        return new self("This project is On Hold until {$issues} ".(str_contains($issues, ',') ? 'are' : 'is').' verified as fixed, or the hold is lifted by exception on the Issues tab.');
    }

    public static function holdNeedsOwnerAndDate(): self
    {
        return new self('A blocker needs an owner and a target resolution date.');
    }

    public static function issueIncomplete(): self
    {
        return new self('Choose a category and a priority, and describe the issue.');
    }

    public static function issueNotOpen(string $issue): self
    {
        return new self("{$issue} is already resolved or closed.");
    }

    public static function issueNotResolved(string $issue): self
    {
        return new self("{$issue} has not been marked resolved, so there is nothing to verify.");
    }

    public static function issueNotHolding(string $issue): self
    {
        return new self("{$issue} is not holding the project.");
    }

    public static function escalationRecipientInvalid(): self
    {
        return new self('Escalate to another member of staff who can act on it.');
    }

    public static function resolutionRequired(): self
    {
        return new self('Say what was done, or what is still wrong.');
    }

    public static function holdExceptionRequired(): self
    {
        return new self('Say why the project may proceed while the issue is still open.');
    }

    public static function notAuthorisedForIssue(string $issue): self
    {
        return new self("You are not authorised to do that on {$issue}.");
    }

    public static function formUnknown(string $code): self
    {
        return new self("There is no field form {$code}.");
    }

    public static function formNotEditable(string $record): self
    {
        return new self("{$record} has been handed in. Reopen it as a new revision to change it.");
    }

    public static function formEmpty(): self
    {
        return new self('Fill in at least one field before handing the form in.');
    }

    public static function formNotAwaitingCheck(string $record): self
    {
        return new self("{$record} is not waiting for a check.");
    }

    public static function formNotHandedIn(string $record): self
    {
        return new self("{$record} has not been handed in, so there is nothing to reopen. Edit it instead.");
    }

    public static function notAuthorisedForForm(string $form): self
    {
        return new self("You are not authorised to sign {$form}.");
    }

    public static function returnReasonRequired(): self
    {
        return new self('Say what has to be corrected before sending the form back.');
    }
}
