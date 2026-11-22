<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Implementer\Actions\WarnOfExpiringAgreements;
use Illuminate\Console\Command;

class AgreementRenewals extends Command
{
    protected $signature = 'wms:agreement-renewals';

    protected $description = 'Warn the team about partner agreements that end within two months';

    public function handle(WarnOfExpiringAgreements $warn): int
    {
        $count = $warn->handle();

        $this->info($count === 0 ? 'No agreements due for renewal.' : "{$count} agreement(s) announced.");

        return self::SUCCESS;
    }
}
