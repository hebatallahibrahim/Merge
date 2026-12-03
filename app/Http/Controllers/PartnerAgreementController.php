<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Implementer\Models\ImplementerAgreement;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A partner's annual agreement: laid out for printing or saving as PDF,
 * and its signed copy (client, 3 December 2026). The charity's staff only,
 * as the agreements tab is; the policy refuses partners.
 */
class PartnerAgreementController extends Controller
{
    /** Opened in the browser; the upload accepts nothing else. */
    private const TYPES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    public function print(ImplementerAgreement $agreement): View
    {
        Gate::authorize('view', $agreement);

        $agreement->loadMissing(['implementer', 'prices.country', 'prices.region', 'prices.wellType']);

        return view('agreements.annual-print', [
            'agreement' => $agreement,
            'partner' => $agreement->implementer,
            'charity' => config('wms.agreement.charity'),
            'contracts' => $agreement->contracts()->with('project')->orderBy('id')->get(),
        ]);
    }

    public function file(ImplementerAgreement $agreement): StreamedResponse
    {
        Gate::authorize('view', $agreement);

        $path = $agreement->signed_file_path;
        abort_unless(filled($path) && Storage::disk('local')->exists($path), 404);

        $type = self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;

        return Storage::disk('local')->response($path, $agreement->code.'.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Content-Type' => $type ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ], $type !== null ? 'inline' : 'attachment');
    }
}
