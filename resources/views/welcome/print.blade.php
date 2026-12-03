{{--
    The Welcome page's figures for the filters it was opened with.
    Printed, or saved as PDF, from the browser's own print dialog.
--}}
@php
    $bar = fn (int $value, int $max): string => max($value > 0 ? 2 : 0, $max > 0 ? $value / $max * 100 : 0).'%';
    $activeMax = max(1, collect($active['segments'])->max('value'));
    $countryMax = max(1, collect($countries)->max('wells') ?? 1);
    $queueMax = max(1, max($queues ?: [0]));
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>WMS overview · {{ $scope }}</title>
    <style>
        @page { size: A4; margin: 16mm 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f4f6; color: #111827; font: 10.5pt/1.45 "Segoe UI", Arial, sans-serif; }
        .sheet { max-width: 210mm; margin: 24px auto; padding: 16mm 14mm; background: #fff; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
        .toolbar { max-width: 210mm; margin: 16px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
        .toolbar button { font: inherit; padding: 6px 14px; border-radius: 6px; border: 1px solid #d1d5db; background: #fff; cursor: pointer; }
        .toolbar .primary { background: #FFC200; border-color: #E6AF00; font-weight: 600; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #FFC200; padding-bottom: 10px; }
        header img { height: 44px; }
        h1 { margin: 4px 0 0; font-size: 16pt; }
        .ref { text-align: right; font-size: 9.5pt; color: #4b5563; }
        h2 { margin: 18px 0 8px; font-size: 11pt; color: #374151; }
        .figures { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
        .figure { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px; }
        .figure b { display: block; font-size: 18pt; line-height: 1.1; }
        .figure span { font-size: 9pt; color: #6b7280; }
        .rows { display: grid; gap: 4px; }
        .row { display: grid; grid-template-columns: 34% 1fr 3.5em; gap: 8px; align-items: center; font-size: 9.5pt; }
        .track { height: 8px; background: #f3f4f6; border-radius: 4px; overflow: hidden; }
        .track i { display: block; height: 100%; border-radius: 4px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .row b { text-align: right; font-variant-numeric: tabular-nums; }
        .two { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
        .muted { color: #6b7280; font-size: 9pt; }
        footer { margin-top: 22px; font-size: 8.5pt; color: #6b7280; }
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
                <h1>Water wells overview</h1>
            </div>
            <div class="ref">
                <div><strong>{{ $scope }}</strong></div>
                <div>Prepared {{ now()->format('d M Y, H:i') }}</div>
            </div>
        </header>

        <h2>At a glance</h2>
        <div class="figures">
            <div class="figure"><b>{{ number_format($awaiting['count']) }}</b><span>Gifts awaiting a country</span></div>
            <div class="figure"><b>{{ number_format($funded['count']) }}</b><span>Open wells funded 70% or more ({{ $funded['percent'] }}% of {{ $funded['of'] }})</span></div>
            <div class="figure"><b>{{ number_format($active['count']) }}</b><span>Active wells</span></div>
            <div class="figure"><b>{{ number_format($completed['count']) }}</b><span>Completed wells</span></div>
        </div>

        <div class="two">
            <section>
                <h2>Active wells by stage</h2>
                <div class="rows">
                    @foreach ($active['segments'] as $segment)
                        <div class="row"><span>{{ $segment['label'] }}</span><span class="track"><i style="width: {{ $bar($segment['value'], $activeMax) }}; background: {{ $segment['colour'] }}"></i></span><b>{{ $segment['value'] }}</b></div>
                    @endforeach
                </div>
            </section>
            <section>
                <h2>Completed by year</h2>
                <div class="rows">
                    @foreach ($completed['bars'] as $year)
                        <div class="row"><span>{{ $year['label'] }}</span><span class="track"><i style="width: {{ $bar($year['value'], $completed['max']) }}; background: #16a34a"></i></span><b>{{ $year['value'] }}</b></div>
                    @endforeach
                </div>
            </section>
        </div>

        <div class="two">
            <section>
                <h2>Action queues</h2>
                <div class="rows">
                    @foreach ($queues as $name => $count)
                        <div class="row"><span>{{ $name }}</span><span class="track"><i style="width: {{ $bar($count, $queueMax) }}; background: #ef4444"></i></span><b>{{ $count }}</b></div>
                    @endforeach
                </div>
            </section>
            <section>
                <h2>Wells by country</h2>
                <div class="rows">
                    @forelse ($countries as $country)
                        <div class="row"><span>{{ $country['name'] }}</span><span class="track"><i style="width: {{ $bar($country['wells'], $countryMax) }}; background: #f59e0b"></i></span><b>{{ number_format($country['wells']) }}</b></div>
                    @empty
                        <p class="muted">No wells with a country for these filters.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <footer>From the Water Management System, {{ now()->format('d M Y') }}. Imported wells count in the year of their Project ID.</footer>
    </main>
</body>
</html>
