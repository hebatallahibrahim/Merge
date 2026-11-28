<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who may do what.
 *
 * Deliberately coarse. The client has not yet defined approval authority
 * per engineering gate, so roles cover the broad functions and the finer
 * grants can be added once that is settled.
 */
enum UserRole: string
{
    case Administrator = 'administrator';
    case Operations = 'operations';
    case Engineering = 'engineering';
    case Programmes = 'programmes';
    case Finance = 'finance';
    case DonorCare = 'donor_care';
    case Viewer = 'viewer';

    // A partner's own staff (6 November 2026). Sees only its own wells,
    // hands in the evidence for them and accepts their agreements.
    case Partner = 'partner';

    public function label(): string
    {
        return match ($this) {
            self::Administrator => 'Administrator',
            self::Operations => 'Operations',
            self::Engineering => 'Engineering',
            self::Programmes => 'Programmes',
            self::Finance => 'Finance',
            self::DonorCare => 'Donor Care',
            self::Viewer => 'Viewer',
            self::Partner => 'Partner',
        };
    }

    /** Assign countries, partners and move projects through stages. */
    public function managesProjects(): bool
    {
        return in_array($this, [self::Administrator, self::Operations], true);
    }

    /** Sign off engineering gates and review deliverables. */
    public function approvesEngineering(): bool
    {
        return in_array($this, [self::Administrator, self::Engineering], true);
    }

    /** Set and adjust agreed rates. */
    public function managesRates(): bool
    {
        return in_array($this, [self::Administrator, self::Programmes], true);
    }

    /** Record funds received and installments paid. */
    public function managesPayments(): bool
    {
        return in_array($this, [self::Administrator, self::Finance], true);
    }

    /**
     * Write to donors and keep the record of it: Donor Care's own work, with
     * Operations, who raise the questions (client document, 28 November 2026).
     */
    public function contactsDonors(): bool
    {
        return in_array($this, [self::Administrator, self::Operations, self::DonorCare], true);
    }

    /**
     * Changes a project's work: files documents, raises and works issues.
     * Finance reviews all of it but changes only the money, in the
     * Payments tab and the financial details (the client's Finance
     * workflow, 28 November 2026).
     */
    public function worksOnProjects(): bool
    {
        return ! $this->isReadOnly() && $this !== self::Finance;
    }

    /**
     * Nothing of the charity's own to change. A partner works only through
     * what is opened to it on its own wells (isPartner()).
     */
    public function isReadOnly(): bool
    {
        return $this === self::Viewer || $this === self::Partner;
    }

    public function isPartner(): bool
    {
        return $this === self::Partner;
    }
}
