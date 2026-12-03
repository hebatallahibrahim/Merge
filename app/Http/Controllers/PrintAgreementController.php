<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Contract\Models\Contract;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * A well's agreement as a page to print or save as PDF, from the
 * browser's own print dialog. Whoever may open the project may print it,
 * which for a partner means its own wells only.
 */
class PrintAgreementController extends Controller
{
    public function __invoke(Contract $contract): View
    {
        $contract->loadMissing(['project.country', 'project.region', 'project.wellType', 'implementer', 'signedBy', 'acceptedBy']);

        Gate::authorize('viewAgreement', $contract->project);

        return view('agreements.print', [
            'contract' => $contract,
            'project' => $contract->project,
            'partner' => $contract->implementer,
            // The partner's annual agreement it falls under (3 December 2026).
            'annual' => $contract->annualAgreement(),
            'charity' => config('wms.agreement.charity'),
            'title' => config('wms.agreement.title'),
            'terms' => config('wms.agreement.terms', []),
        ]);
    }
}
