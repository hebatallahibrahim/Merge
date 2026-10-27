<?php

declare(strict_types=1);

namespace App\Domain\Implementer\Support;

use Illuminate\Support\Facades\DB;

/**
 * Hands out partner and agreement codes.
 *
 *   partner    PRT-PAK-001          country + a number within that country
 *   agreement  AGR-PAK-001-2026-01  the partner's part + the year it starts
 *                                   + a number within that partner and year
 *
 * The country is the first one the partner was registered in, and the
 * code does not change if the partner later works elsewhere: it is
 * written on contracts. A partner registered with no country yet is GEN.
 *
 * Built on the query builder rather than the models so the migration
 * that codes existing partners uses exactly the same rules.
 */
final class PartnerCodes
{
    public const PARTNER_PATTERN = '/^PRT-([A-Z]{3})-(\d{3,})$/';

    public function nextPartnerCode(int $implementerId): string
    {
        $iso3 = DB::table('country_implementer')
            ->join('countries', 'countries.id', '=', 'country_implementer.country_id')
            ->where('country_implementer.implementer_id', $implementerId)
            ->orderBy('country_implementer.created_at')
            ->orderBy('country_implementer.country_id')
            ->value('countries.iso3');

        $prefix = 'PRT-'.strtoupper($iso3 ?: 'GEN').'-';

        return $prefix.str_pad((string) ($this->highest('implementers', $prefix) + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  string  $validFrom  The agreement's start date; its year goes in the code.
     */
    public function nextAgreementCode(int $implementerId, string $validFrom): string
    {
        $partner = DB::table('implementers')->where('id', $implementerId)->value('code');

        // Partners are coded before their agreements (see
        // ImplementerAgreement); GEN keeps the format should one slip.
        $partnerPart = $partner !== null && preg_match(self::PARTNER_PATTERN, $partner, $m)
            ? "{$m[1]}-{$m[2]}"
            : 'GEN-'.str_pad((string) $implementerId, 3, '0', STR_PAD_LEFT);

        $prefix = "AGR-{$partnerPart}-".substr($validFrom, 0, 4).'-';

        return $prefix.str_pad((string) ($this->highest('implementer_agreements', $prefix) + 1), 2, '0', STR_PAD_LEFT);
    }

    /**
     * The largest number already used after a prefix. Read in PHP: the
     * suffix is not a fixed width once it passes 999 (or 99), and string
     * order would put 1000 before 999.
     */
    private function highest(string $table, string $prefix): int
    {
        return (int) DB::table($table)
            ->where('code', 'like', $prefix.'%')
            ->pluck('code')
            ->map(fn (string $code): string => substr($code, strlen($prefix)))
            ->filter(fn (string $n): bool => ctype_digit($n))
            ->map(fn (string $n): int => (int) $n)
            ->max();
    }
}
