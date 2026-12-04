{{-- One KPI's chart, from the 'chart' entry ProjectKpis::figures() gives it. --}}
@php($ringLength = 2 * M_PI * 30)

@switch($chart['type'] ?? null)
    @case('split')
        @php($total = max(1, array_sum(array_column($chart['parts'], 'value'))))
        <div class="wms-kpi__bar" role="img" aria-label="Wells by work status">
            @forelse ($chart['parts'] as $part)
                <span style="width: {{ $part['value'] / $total * 100 }}%; background: {{ $part['colour'] }}" title="{{ $part['label'] }}: {{ $part['value'] }}"></span>
            @empty
                <span class="wms-kpi__bar-empty"></span>
            @endforelse
        </div>
        <ul class="wms-kpi__legend">
            @foreach ($chart['parts'] as $part)
                <li><i style="background: {{ $part['colour'] }}"></i>{{ $part['label'] }} <b>{{ $part['value'] }}</b></li>
            @endforeach
        </ul>
        @break

    @case('columns')
        @php($max = max(1, max(array_column($chart['bars'], 'value') ?: [0])))
        <div class="wms-kpi__columns" style="grid-template-columns: repeat({{ max(1, count($chart['bars'])) }}, minmax(0, 1fr))" role="img" aria-label="Wells completed over the period">
            @foreach ($chart['bars'] as $bar)
                <div class="wms-kpi__column" title="{{ $bar['label'] }}: {{ $bar['value'] }}">
                    <span class="wms-kpi__column-value">{{ $bar['value'] ?: '' }}</span>
                    <span class="wms-kpi__column-bar" style="height: {{ max($bar['value'] > 0 ? 6 : 2, $bar['value'] / $max * 100) }}%"></span>
                    <span class="wms-kpi__column-label">{{ $bar['label'] }}</span>
                </div>
            @endforeach
        </div>
        @break

    @case('ring')
        <div class="wms-perf__ring-row">
            <svg class="wms-kpi__ring" viewBox="0 0 80 80" role="img" aria-label="{{ $chart['percent'] === null ? 'Nothing to measure yet' : $chart['percent'].'%' }}">
                <circle cx="40" cy="40" r="30" class="wms-kpi__ring-track" />
                @if ($chart['percent'] !== null)
                    <circle cx="40" cy="40" r="30" class="wms-kpi__ring-fill {{ $chart['percent'] >= 80 ? 'wms-perf__ring--good' : ($chart['percent'] < 50 ? 'wms-perf__ring--bad' : '') }}"
                        stroke-dasharray="{{ $ringLength * $chart['percent'] / 100 }} {{ $ringLength }}" transform="rotate(-90 40 40)" />
                @endif
                <text x="40" y="45" text-anchor="middle" class="wms-kpi__ring-text">{{ $chart['percent'] === null ? '—' : $chart['percent'].'%' }}</text>
            </svg>
            <p class="wms-kpi__note">{{ $chart['whole'] === 0 ? 'Nothing to measure in this period.' : $chart['part'].' of '.$chart['whole'] }}</p>
        </div>
        @break

    @case('bars')
        @php($max = max(1, max(array_column($chart['rows'], 'value') ?: [0])))
        @if ($chart['rows'] === [])
            <p class="wms-kpi__note wms-kpi__note--good">None.</p>
        @else
            <ul class="wms-perf__bars">
                @foreach ($chart['rows'] as $row)
                    <li>
                        <span class="wms-perf__bars-label">{{ $row['label'] }}</span>
                        <span class="wms-perf__bars-track"><span style="width: {{ $row['value'] > 0 ? max(2, $row['value'] / $max * 100) : 0 }}%; background: {{ $row['colour'] }}"></span></span>
                        <b>{{ $row['value'] }}</b>
                    </li>
                @endforeach
            </ul>
        @endif
        @break

    @case('variance')
        @php($span = max(0.3, $chart['limit'] * 2, ...array_map('abs', $chart['points'] ?: [0])))
        @php($at = fn (float $v): float => 50 + max(-1, min(1, $v / $span)) * 50)
        @if ($chart['points'] === [])
            <p class="wms-kpi__note">No reconciled wells in scope yet.</p>
        @else
            <div class="wms-perf__variance" role="img" aria-label="Each reconciled well's spending against its budget">
                <span class="wms-perf__variance-band" style="left: {{ $at(-$chart['limit']) }}%; right: {{ 100 - $at($chart['limit']) }}%"></span>
                <span class="wms-perf__variance-zero"></span>
                @foreach ($chart['points'] as $point)
                    <span class="wms-perf__variance-dot {{ abs($point) > $chart['limit'] ? 'is-out' : '' }}" style="left: {{ $at($point) }}%" title="{{ sprintf('%+.1f%%', $point * 100) }}"></span>
                @endforeach
            </div>
            <div class="wms-perf__variance-scale"><span>Under Budget</span><span>Budget</span><span>Over Budget</span></div>
            <p class="wms-kpi__note">Shaded: within ±{{ round($chart['limit'] * 100) }}%. Red dots need an explanation.</p>
        @endif
        @break

    @case('alert')
        <p class="wms-perf__alert wms-perf__alert--{{ $chart['tone'] }}">{{ $chart['text'] }}</p>
        @break
@endswitch
