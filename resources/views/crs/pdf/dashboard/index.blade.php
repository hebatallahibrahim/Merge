<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Dashboard | Baitulmaal</title>
    <style>
        @page { margin: 24pt 30pt 32pt; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #131c2c; font: 10pt "DejaVu Sans", sans-serif; }
        h1, h2, h3, p { margin: 0; }
        h1 { font-size: 24pt; }
        h2 { font-size: 15pt; }
        h3 { font-size: 11pt; }
        small, .muted { color: #546176; }
        .small { font-size: 8pt; }
        .right { text-align: right; }
        .keep { page-break-inside: avoid; }
        .brand { color: #805700; font-weight: bold; font-size: 9pt; letter-spacing: 1pt; }
        .masthead { border-bottom: 2pt solid #ffb81c; padding-bottom: 6pt; margin-bottom: 7pt; }
        .filter { display: inline-block; background: #fff4da; padding: 3pt 7pt; margin: 5pt 4pt 0 0; }
        .section-label { color: #546176; font-weight: bold; font-size: 8pt; text-transform: uppercase; margin: 5pt 0 3pt; }
        .grid { width: 100%; table-layout: fixed; border-spacing: 0; }
        .grid > tbody > tr > td { vertical-align: top; padding-right: 8pt; }
        .grid > tbody > tr > td:last-child { padding-right: 0; }
        .card { width: 24.2%; border: 1pt solid #dce1e8; padding: 4pt 7pt; background: #fafbfc; }
        .metric { color: #101827; font-weight: bold; font-size: 16pt; margin: 2pt 0; }
        .efficiency-metrics { width: 100%; table-layout: fixed; border-spacing: 0; margin-top: 2pt; }
        .efficiency-metrics td { width: 50%; padding-right: 3pt; font-size: 7pt; }
        .efficiency-metrics td + td { border-left: 1pt solid #dce1e8; padding: 0 0 0 5pt; }
        .efficiency-metrics .metric-label { height: 18pt; line-height: 9pt; font-weight: bold; color: #546176; }
        .efficiency-metrics .metric { font-size: 12pt; margin: 0; }
        .report-grid { width: 100%; table-layout: fixed; border-spacing: 0; }
        .report-grid td { vertical-align: top; }
        .report-grid .gutter { width: 1.05%; }
        .chart-heading { width: 32.6%; }
        .chart-row { margin: 7pt 0 0; }
        .chart-row .chart-title, .chart-row .chart-body, .chart-row .chart-foot {
            border-left: 1pt solid #dce1e8;
            border-right: 1pt solid #dce1e8;
        }
        .chart-row .chart-foot { border-bottom: 1pt solid #dce1e8; }
        .chart { border: 1pt solid #dce1e8; }
        .chart-title { padding: 4pt 7pt; background: #fff4da; border-top: 2pt solid #ffb81c; }
        .chart-body { padding: 3pt 7pt; }
        .chart-foot { background: #faf6eb; padding: 4pt 7pt; font-size: 8pt; }
        .plot { display: block; width: 100%; height: 66pt; }
        .legend { width: 100%; border-collapse: collapse; font-size: 8pt; }
        .legend td { padding: 2pt 0; vertical-align: top; }
        .swatch { display: inline-block; width: 6pt; height: 6pt; margin-right: 4pt; }
        .block { margin-top: 9pt; }
        .rows { width: 100%; border-collapse: collapse; }
        .rows th, .rows td { padding: 5pt 8pt; border-bottom: 1pt solid #e1e5ea; text-align: left; vertical-align: top; }
        .rows th { background: #f3f5f8; font-size: 8pt; color: #49576a; }
        .rows .right { text-align: right; }
        .rows tr { page-break-inside: avoid; }
        .rows thead { display: table-header-group; }
        .map { margin: 6pt 0; width: 100%; height: 187pt; border: 1pt solid #cedce4; }
        .map-list-title { margin-top: 7pt; padding: 3pt 5pt; font-size: 9pt; background: #f3f5f8; page-break-after: avoid; }
        .map-list { font-size: 8pt; table-layout: fixed; }
        .map-list th, .map-list td { padding: 1.5pt 5pt; line-height: 10pt; border-bottom-width: 0.5pt; }
        .map-list .gutter { width: 1%; background: white; border: 0; padding: 0; }
    </style>
</head>
<body>
    <header class="masthead">
        <p class="brand">BAITULMAAL <span class="muted small"> · {{ $generatedOn }}</span></p>
        <h1>Dashboard</h1>
        @forelse ($filters as $label => $value)
            <span class="filter small"><strong>{{ $label }}</strong> {{ $value }}</span>
        @empty
            <span class="filter small">All projects · all years</span>
        @endforelse
    </header>

    @if (!$groups && !$charts && $sector === null && $map === null)
        <p class="muted">No dashboard sections are available for your account.</p>
    @endif

    @if ($groups)
        <section class="keep">
            <h2>Key figures</h2>
            @foreach ($groups as $group)
                <p class="section-label">{{ $group['title'] }}</p>
                <table class="report-grid"><tbody><tr>
                    @foreach ($group['cards'] as $card)
                        @unless($loop->first)<td class="gutter"></td>@endunless
                        <td class="card">
                            <p class="small"><strong>{{ $card['label'] }}</strong></p>
                            @if (isset($card['metrics']))
                                <table class="efficiency-metrics"><tbody><tr>
                                    @foreach ($card['metrics'] as $metric)
                                        <td>
                                            <p class="metric-label">{{ $metric['label'] }}</p>
                                            <p class="metric">{{ $metric['value'] }}</p>
                                            <p class="muted">{{ $metric['description'] }}</p>
                                            @if (isset($metric['trend']))
                                                <p class="muted">{{ sprintf('%+d%%', $metric['trend']) }} vs {{ $comparisonYear }}</p>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr></tbody></table>
                            @else
                                <p class="metric">{{ $card['exact'] }}</p>
                                <p class="small muted">
                                    @if (isset($card['split']))
                                        Cash {{ $card['split']['cash'] }}% · In-kind {{ $card['split']['inkind'] }}%
                                    @else
                                        {{ $card['sub'] }}
                                    @endif
                                </p>
                                @if (isset($card['trend']))
                                    <p class="muted small">{{ sprintf('%+d%%', $card['trend']) }} vs {{ $comparisonYear }}</p>
                                @endif
                            @endif
                        </td>
                    @endforeach
                </tr></tbody></table>
            @endforeach
        </section>
    @endif

    @foreach (array_chunk($charts, 3) as $row)
        @php($cells = array_pad($row, 3, null))
        <table class="report-grid chart-row keep">
            <tbody>
                <tr>
                    @foreach ($cells as $chart)
                        @unless($loop->first)<td class="gutter"></td>@endunless
                        <td @class(['chart-heading', 'chart-title' => $chart !== null])>
                            @if ($chart !== null)
                                <h3>{{ $chart['title'] }}</h3>
                                @if ($chart['subtitle'])
                                    <p class="small muted">{{ $chart['subtitle'] }}</p>
                                @endif
                            @endif
                        </td>
                    @endforeach
                </tr>
                <tr>
                    @foreach ($cells as $chart)
                        @unless($loop->first)<td class="gutter"></td>@endunless
                        <td @class(['chart-body' => $chart !== null])>
                            @if ($chart !== null)
                                @include('crs.pdf.dashboard.chart', ['chart' => $chart])
                            @endif
                        </td>
                    @endforeach
                </tr>
                <tr>
                    @foreach ($cells as $chart)
                        @unless($loop->first)<td class="gutter"></td>@endunless
                        <td @class(['chart-foot' => $chart !== null])>
                            @if ($chart !== null && !$chart['empty'])
                                @if ($chart['isPhaseChart'])
                                    @foreach ($chart['tiles'] as $tile)
                                        {{ $tile['label'] }} <strong>{{ $tile['value'] }}</strong>@unless($loop->last) · @endunless
                                    @endforeach
                                @elseif ($chart['growth'] !== null)
                                    Average annual change <strong>{{ sprintf('%+d%%', $chart['growth']) }}</strong><br>
                                    <span class="muted">{{ $chart['basis'] }}@if($chart['asOf']) · as of {{ $chart['asOf'] }}@endif</span>
                                @endif
                            @endif
                        </td>
                    @endforeach
                </tr>
            </tbody>
        </table>
    @endforeach

    @if ($sector !== null)
        <section class="chart block keep">
            <div class="chart-title">
                <h2>{{ $sector['title'] }}</h2>
                <p class="muted small">{{ $sector['copy']['subtitle'] }}</p>
            </div>
            @if ($sector['empty'])
                <p class="chart-body muted">{{ $sector['copy']['empty'] }}</p>
            @else
                <table class="grid"><tbody><tr>
                    <td style="width: 23%; text-align: center; padding: 12pt">
                        @include('crs.pdf.dashboard.donut', ['slices' => $sector['slices'], 'size' => 96])
                        <p class="metric">{{ $sector['total'] }}</p>
                        <p class="small muted">{{ $sector['copy']['total'] }}</p>
                    </td>
                    <td>
                        <table class="rows small">
                            <thead><tr><th>Sector</th><th class="right">Amount</th><th class="right">Share</th><th class="right">Projects</th><th class="right">Beneficiaries</th></tr></thead>
                            <tbody>
                                @foreach ($sector['slices'] as $slice)
                                    <tr>
                                        <td><span class="swatch" style="background-color: {{ $slice['color'] }}"></span>{{ $slice['name'] }}</td>
                                        <td class="right">{{ $slice['amount'] }}</td>
                                        <td class="right">{{ $slice['pct'] }}</td>
                                        <td class="right">{{ $slice['programs'] }}</td>
                                        <td class="right">{{ $slice['beneficiaries'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </td>
                </tr></tbody></table>
                <p class="chart-foot">{{ $sector['totalPrograms'] }} projects · {{ $sector['totalBeneficiaries'] }} beneficiaries</p>
            @endif
        </section>
    @endif

    @if ($map !== null)
        @include('crs.pdf.dashboard.footprint')
    @endif
</body>
</html>
