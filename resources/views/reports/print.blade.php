{{--
    A well's final project report or donor impact report, made from the
    record. Printed, or saved as PDF, from the browser's own print dialog.
--}}
@php
    $money = fn (?float $v) => $v === null ? '—' : \Illuminate\Support\Number::currency($v, $finances['currency'] ?? 'USD');
    $title = $report->typeLabel();
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ $project->project_id }}</title>
    <style>
        @page { size: A4; margin: 18mm 16mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f4f6; color: #111827; font: 11pt/1.5 "Segoe UI", Arial, sans-serif; }
        .sheet { max-width: 210mm; margin: 24px auto; padding: 18mm 16mm; background: #fff; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
        .toolbar { max-width: 210mm; margin: 16px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
        .toolbar button { font: inherit; padding: 6px 14px; border-radius: 6px; border: 1px solid #d1d5db; background: #fff; cursor: pointer; }
        .toolbar .primary { background: #FFC200; border-color: #E6AF00; font-weight: 600; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #FFC200; padding-bottom: 10px; }
        header img { height: 48px; }
        h1 { margin: 0; font-size: 17pt; }
        .ref { text-align: right; font-size: 9.5pt; color: #4b5563; }
        h2 { margin: 18px 0 6px; font-size: 11.5pt; text-transform: uppercase; letter-spacing: .04em; color: #4b5563; }
        table { width: 100%; border-collapse: collapse; }
        table.facts th { width: 34%; text-align: left; font-weight: 600; vertical-align: top; padding: 4px 8px 4px 0; }
        table.facts td { padding: 4px 0; vertical-align: top; }
        table.list th, table.list td { text-align: left; padding: 4px 6px; border-bottom: 1px solid #e5e7eb; font-size: 10pt; vertical-align: top; }
        table.list th { background: #f9fafb; }
        .muted { color: #6b7280; }
        .photos { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
        .photos img { width: 100%; height: 120px; object-fit: cover; border-radius: 4px; }
        .pre { white-space: pre-line; }
        footer { margin-top: 24px; font-size: 8.5pt; color: #6b7280; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; padding: 0; box-shadow: none; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="history.length > 1 ? history.back() : window.close()">Back</button>
        <button type="button" class="primary" onclick="window.print()">Print / Save as PDF</button>
    </div>

    <main class="sheet">
        <header>
            <div>
                <img src="{{ asset('images/logo-hexa.png') }}" alt="">
                <h1>{{ $title }}</h1>
            </div>
            <div class="ref">
                <div><strong>{{ $project->project_id }}</strong></div>
                <div>Prepared {{ now()->format('d M Y') }}</div>
                @if ($report->due_date)
                    <div>Due {{ $report->due_date->format('d M Y') }}</div>
                @endif
            </div>
        </header>

        <h2>The well</h2>
        <table class="facts">
            <tr><th>Project</th><td>{{ $project->project_id }} · {{ $project->wellType?->name ?? '—' }}</td></tr>
            <tr><th>Location</th><td>{{ collect([$project->village, $project->district, $project->region?->name, $project->country?->name])->filter()->implode(', ') ?: '—' }}</td></tr>
            @if ($project->latitude && $project->longitude)
                <tr><th>GPS</th><td>{{ $project->latitude }}, {{ $project->longitude }}</td></tr>
            @endif
            <tr><th>Depth</th><td>{{ $project->actual_depth ? $project->actual_depth.' m' : '—' }}</td></tr>
            <tr><th>Completed</th><td>{{ $project->completed_at?->format('d M Y') ?? 'Not yet' }}</td></tr>
            <tr><th>Partner</th><td>{{ $project->implementer?->name ?? '—' }}</td></tr>
            @if ($beneficiaries)
                <tr><th>Who it serves</th><td class="pre">{{ $beneficiaries }}</td></tr>
            @endif
        </table>

        <h2>The gift</h2>
        <table class="facts">
            <tr><th>Donor</th><td>{{ $project->donation?->donor_name ?? $project->historical_donor_name ?? '—' }}</td></tr>
            @if ($project->dedication)
                <tr><th>Dedication</th><td class="pre">{{ $project->dedication }}</td></tr>
            @endif
            @if ($project->donation?->received_at ?? null)
                <tr><th>Received</th><td>{{ \Illuminate\Support\Carbon::parse($project->donation->received_at)->format('d M Y') }}</td></tr>
            @endif
        </table>

        <h2>How the work went</h2>
        <table class="list">
            <tr><th>Stage</th><th>Status</th><th>Signed off</th></tr>
            @foreach ($stages as $stage)
                <tr>
                    <td>{{ $stage->sequence }}. {{ $stage->stage->label() }}</td>
                    <td>{{ str($stage->status)->headline() }}</td>
                    <td>{{ $stage->approved_at?->format('d M Y') ?? $stage->completed_at?->format('d M Y') ?? '—' }}</td>
                </tr>
            @endforeach
        </table>

        @if ($photos->isNotEmpty())
            <h2>Photographs</h2>
            <div class="photos">
                @foreach ($photos as $photo)
                    @if ($photo->file_path)
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photo->file_path) }}" alt="">
                    @elseif ($photo->url)
                        <a href="{{ $photo->url }}">{{ $photo->title }}</a>
                    @endif
                @endforeach
            </div>
        @endif

        @if ($followUps->isNotEmpty())
            <h2>After handover</h2>
            <table class="list">
                <tr><th>Visited</th><th>Found</th><th>Action</th></tr>
                @foreach ($followUps as $visit)
                    <tr>
                        <td>{{ $visit->visited_on?->format('d M Y') ?? '—' }}</td>
                        <td>{{ \App\Domain\Project\Models\ProjectFollowUp::STATUSES[$visit->operational_status] ?? '—' }}</td>
                        <td>{{ $visit->repair_action ?? '—' }}</td>
                    </tr>
                @endforeach
            </table>
        @endif

        @if ($isFinal)
            <h2>Finances</h2>
            <table class="facts">
                <tr><th>Approved budget</th><td>{{ $money($finances['budget']) }}</td></tr>
                <tr><th>Received</th><td>{{ $money($finances['received']) }}</td></tr>
                <tr><th>Contract</th><td>{{ $money($finances['committed']) }}</td></tr>
                <tr><th>Paid to the partner</th><td>{{ $money($finances['paid']) }}</td></tr>
                <tr><th>Other expenses</th><td>{{ $money($finances['expenses']) }}</td></tr>
                <tr><th>{{ $finances['balance'] >= 0 ? 'Surplus' : 'Shortfall' }}</th><td>{{ $money(abs($finances['balance'])) }}</td></tr>
                <tr><th>Reconciled</th><td>{{ $reconciliation ? $reconciliation->reconciled_at->format('d M Y').($reconciliation->explanation ? ' · '.$reconciliation->explanation : '') : 'Not yet' }}</td></tr>
            </table>

            @if ($changes->isNotEmpty())
                <h2>Approved changes</h2>
                <table class="list">
                    <tr><th>Request</th><th>Type</th><th>Change</th></tr>
                    @foreach ($changes as $change)
                        <tr><td>{{ $change->reference }}</td><td>{{ $change->typeLabel() }}</td><td>{{ $change->revised_specification }}</td></tr>
                    @endforeach
                </table>
            @endif

            @if ($issues->isNotEmpty())
                <h2>Issues</h2>
                <table class="list">
                    <tr><th>Issue</th><th>Description</th><th>Status</th></tr>
                    @foreach ($issues as $issue)
                        <tr><td>{{ $issue->reference }}</td><td>{{ $issue->description }}</td><td>{{ $issue->statusLabel() }}</td></tr>
                    @endforeach
                </table>
            @endif
        @endif

        <footer>Made from the project record in the Water Management System on {{ now()->format('d M Y H:i') }}.</footer>
    </main>
</body>
</html>
