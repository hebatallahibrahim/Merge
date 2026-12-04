<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a partner login may do on its own wells, ticked per login on the
 * partner's Logins tab (6 November 2026). Seeing the wells themselves and
 * their stages is not optional: without that a login is no use.
 */
enum PartnerPermission: string
{
    case HandInEvidence = 'hand_in_evidence';
    case SendForReview = 'send_for_review';
    case ViewAgreement = 'view_agreement';
    case AcceptAgreement = 'accept_agreement';
    case ViewPayments = 'view_payments';
    case ViewDocuments = 'view_documents';
    case ViewTechnicalChanges = 'view_technical_changes';

    public function label(): string
    {
        return match ($this) {
            self::HandInEvidence => 'Start stages and hand in photos, documents and forms',
            self::SendForReview => 'Send a Stage for Review',
            self::ViewAgreement => 'Read and Print the Agreement',
            self::AcceptAgreement => 'Accept the Agreement for the Partner',
            self::ViewPayments => 'See the Payments Made to the Partner',
            self::ViewDocuments => 'See the Project Documents',
            self::ViewTechnicalChanges => 'See Technical Changes',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $p): array => [$p->value => $p->label()])->all();
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_map(fn (self $p): string => $p->value, self::cases());
    }
}
