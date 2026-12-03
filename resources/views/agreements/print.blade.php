{{--
    One well's agreement, laid out for A4. Printed, or saved as PDF, from
    the browser's own print dialog; the buttons do not print.
--}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $contract->reference }} · {{ $project->project_id }}</title>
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
        table.facts { width: 100%; border-collapse: collapse; }
        table.facts th { width: 34%; text-align: left; font-weight: 600; vertical-align: top; padding: 4px 8px 4px 0; }
        table.facts td { padding: 4px 0; vertical-align: top; }
        table.facts tr + tr th, table.facts tr + tr td { border-top: 1px solid #f3f4f6; }
        .spec { white-space: pre-line; }
        ol.terms { margin: 0; padding-left: 20px; }
        ol.terms li + li { margin-top: 4px; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 28px; }
        .sign { border-top: 1px solid #9ca3af; padding-top: 6px; font-size: 10pt; min-height: 70px; }
        .sign strong { display: block; }
        .accepted { color: #047857; font-weight: 600; }
        .pending { color: #b45309; font-weight: 600; }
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
                <div><strong>{{ $contract->reference }}</strong></div>
                <div>Project {{ $project->project_id }}</div>
                <div>Dated {{ ($contract->signed_at ?? $contract->created_at)?->format('d M Y') }}</div>
            </div>
        </header>

        <h2>Parties</h2>
        <table class="facts">
            <tr><th>The Charity</th><td>{{ $charity }}</td></tr>
            <tr>
                <th>The Partner</th>
                <td>
                    {{ $partner->name }}
                    @if ($partner->contact_name || $partner->contact_email || $partner->contact_phone)
                        <br><small>{{ collect([$partner->contact_name, $partner->contact_email, $partner->contact_phone])->filter()->implode(' · ') }}</small>
                    @endif
                </td>
            </tr>
        </table>

        <h2>The well</h2>
        <table class="facts">
            @if ($contract->project_title)
                <tr><th>Project</th><td>{{ $contract->project_title }}</td></tr>
            @endif
            <tr><th>Type</th><td>{{ $project->wellType?->name ?? '—' }}</td></tr>
            <tr>
                <th>Location</th>
                <td>{{ collect([$project->village, $project->region?->name, $project->country?->name])->filter()->implode(', ') ?: '—' }}</td>
            </tr>
            @if ($project->latitude !== null && $project->longitude !== null)
                <tr><th>GPS</th><td>{{ $project->latitude }}, {{ $project->longitude }}</td></tr>
            @endif
        </table>

        <h2>Specifications</h2>
        <p class="spec">{{ $contract->specifications ?: 'To be set.' }}</p>

        <h2>Price and term</h2>
        <table class="facts">
            <tr><th>Price</th><td><strong>{{ $contract->currency }} {{ number_format((float) $contract->contracted_price, 2) }}</strong></td></tr>
            <tr>
                <th>Annual agreement</th>
                <td>
                    @if ($annual)
                        {{ $annual->displayName() }}
                        <br><small>{{ $annual->valid_from->format('d M Y') }} to {{ $annual->valid_to->format('d M Y') }}</small>
                    @else
                        None on record
                    @endif
                </td>
            </tr>
            <tr><th>Work starts</th><td>{{ $contract->starts_on?->format('d M Y') ?? 'To be set' }}</td></tr>
            <tr><th>Work ends</th><td>{{ $contract->ends_on?->format('d M Y') ?? 'To be set' }}</td></tr>
            @if ($contract->durationDays() !== null)
                <tr><th>Duration</th><td>{{ $contract->durationDays() }} days</td></tr>
            @endif
            @if ($contract->plaque_details)
                <tr><th>Plaque</th><td class="spec">{{ $contract->plaque_details }}</td></tr>
            @endif
        </table>

        <h2>Terms</h2>
        <ol class="terms">
            @foreach ($terms as $term)
                <li>{{ $term }}</li>
            @endforeach
        </ol>

        <div class="signatures">
            <div class="sign">
                <strong>For {{ $charity }}</strong>
                {{ $contract->signedBy?->name ?? '' }}<br>
                {{ $contract->signed_at?->format('d M Y') }}
            </div>
            <div class="sign">
                <strong>For {{ $partner->name }}</strong>
                @if ($contract->isAccepted())
                    <span class="accepted">Accepted online by {{ $contract->accepted_name }}</span><br>
                    {{ $contract->accepted_at->timezone(config('app.timezone'))->format('d M Y, H:i') }}
                    @if ($contract->acceptedBy)
                        <br><small>Login: {{ $contract->acceptedBy->email }}</small>
                    @endif
                @else
                    <span class="pending">Not yet accepted</span>
                @endif
            </div>
        </div>

        <footer>
            Generated by the Water Management System on {{ now()->format('d M Y, H:i') }}.
            @if ($contract->isAccepted())
                Accepted electronically; the system keeps the record of who accepted it and when.
            @endif
        </footer>
    </main>
</body>
</html>
