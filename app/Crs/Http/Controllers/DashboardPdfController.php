<?php

namespace App\Crs\Http\Controllers;

use App\Crs\Exports\DashboardPdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardPdfController extends Controller
{
    public function __invoke(Request $request, DashboardPdf $pdf): StreamedResponse
    {
        $filters = $request->query('filters');
        $fund = $request->query('fund');

        return $pdf->download(is_array($filters) ? $filters : [], is_string($fund) ? $fund : 'all');
    }
}
