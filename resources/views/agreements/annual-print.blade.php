{{--
    A partner's annual agreement, laid out for A4: its term, the rates
    agreed under it and the wells contracted under it. Printed, or saved as
    PDF, from the browser's own print dialog; the buttons do not print.
--}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $agreement->code }} · {{ $partner->name }}</title>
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
        table.list { width: 100%; border-collapse: collapse; font-size: 10pt; }
        table.list th { text-align: left; font-weight: 600; border-bottom: 1px solid #d1d5db; padding: 4px 6px 4px 0; }
        table.list td { border-bottom: 1px solid #f3f4f6; padding: 4px 6px 4px 0; vertical-align: top; }
        table.list .num { text-align: right; font-variant-numeric: tabular-nums; }
        .muted { color: #6b7280; }
        .ok { color: #047857; font-weight: 600; }
        .warn { color: #b45309; font-weight: 600; }
        .bad { color: #b91c1c; font-weight: 600; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-top: 28px; }
        .sign { border-top: 1px solid #9ca3af; padding-top: 6px; font-size: 10pt; min-height: 70px; }
        .sign strong { display: block; }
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
                <h1>Annual agreement</h1>
            </div>
            <div class="ref">
                <div><strong>{{ $agreement->code }}</strong></div>
                <div>{{ $agreement->valid_from->format('d M Y') }} to {{ $agreement->valid_to->format('d M Y') }}</div>
            </div>
        </header>

        <h2>Agreement</h2>
        <table class="facts">
            @if ($agreement->title)
                <tr><th>Title</th><td>{{ $agreement->title }}</td></tr>
            @endif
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
            <tr><th>Term</th><td>{{ $agreement->valid_from->format('d M Y') }} to {{ $agreement->valid_to->format('d M Y') }}</td></tr>
            <tr>
                <th>Status</th>
                <td>
                    @if ($agreement->isExpired())
                        <span class="bad">Expired</span>
                    @elseif ($agreement->isDueForRenewal())
                        <span class="warn">Renew soon</span>
                    @else
                        <span class="ok">Active</span>
                    @endif
                </td>
            </tr>
            <tr><th>Signed copy</th><td>{{ $agreement->hasSignedCopy() ? 'On file' : 'Not uploaded' }}</td></tr>
        </table>

        <h2>Agreed rates</h2>
        @if ($agreement->prices->isEmpty())
            <p class="muted">No rates entered under this agreement.</p>
        @else
            <table class="list">
                <tr><th>Country</th><th>Region</th><th>Well type</th><th class="num">Price</th></tr>
                @foreach ($agreement->prices as $price)
                    <tr>
                        <td>{{ $price->country?->name ?? '—' }}</td>
                        <td>{{ $price->region?->name ?? 'All' }}</td>
                        <td>{{ $price->wellType?->name ?? '—' }}</td>
                        <td class="num">{{ $price->currency }} {{ number_format((float) $price->price, 2) }}</td>
                    </tr>
                @endforeach
            </table>
        @endif

        <h2>Wells contracted under it</h2>
        @if ($contracts->isEmpty())
            <p class="muted">No well agreements under this agreement yet.</p>
        @else
            <table class="list">
                <tr><th>Project ID</th><th>Well agreement</th><th>Signed</th><th class="num">Price</th></tr>
                @foreach ($contracts as $contract)
                    <tr>
                        <td>{{ $contract->project?->project_id ?? '—' }}</td>
                        <td>{{ $contract->reference ?? '—' }}</td>
                        <td>{{ $contract->signed_at?->format('d M Y') ?? 'Not yet' }}</td>
                        <td class="num">{{ $contract->currency }} {{ number_format((float) $contract->contracted_price, 2) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td colspan="3"><strong>{{ $contracts->count() }} {{ Str::plural('well', $contracts->count()) }}</strong></td>
                    <td class="num"><strong>{{ $contracts->pluck('currency')->unique()->count() === 1 ? $contracts->first()->currency.' '.number_format((float) $contracts->sum('contracted_price'), 2) : '' }}</strong></td>
                </tr>
            </table>
        @endif

        <div class="signatures">
            <div class="sign"><strong>For {{ $charity }}</strong></div>
            <div class="sign"><strong>For {{ $partner->name }}</strong></div>
        </div>

        <footer>
            Generated by the Water Management System on {{ now()->format('d M Y, H:i') }}.
            Each well also has its own agreement, which names this one.
        </footer>
    </main>
</body>
</html>
