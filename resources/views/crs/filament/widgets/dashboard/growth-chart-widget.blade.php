<x-filament-widgets::widget style="height: 100%;">
    <div class="gc">
        <style>
            .gc {
                --brand: #FFB81C;
                --brand-ink: #8A5A00;
                --ink2: #374151;
                --m: #6b7280;
                --line: #e5e7eb;
                --grid: #f1f2f4;
                --axis: #d1d5db;
                display: flex;
                flex-direction: column;
                height: 100%;
                border-radius: .75rem;
                background: #fff;
                color: #030712;
                box-shadow: 0 1px 2px rgba(0, 0, 0, .05), 0 0 0 1px rgba(3, 7, 18, .05)
            }

            .dark .gc {
                --brand-ink: #FFB81C;
                --ink2: #d1d5db;
                --m: #9ca3af;
                --line: rgba(255, 255, 255, .1);
                --grid: rgba(255, 255, 255, .06);
                --axis: rgba(255, 255, 255, .2);
                background: #111827;
                color: #fff;
                box-shadow: 0 0 0 1px rgba(255, 255, 255, .1)
            }

            .gc-head {
                display: flex;
                align-items: center;
                gap: .75rem;
                min-height: 4.5rem;
                padding: .75rem 1rem;
                border-top: 4px solid var(--brand);
                border-radius: .75rem .75rem 0 0;
                background: rgba(255, 184, 28, .12)
            }

            .gc-icon {
                display: grid;
                place-items: center;
                flex: none;
                width: 2.25rem;
                height: 2.25rem;
                border-radius: .6rem;
                background: rgba(255, 184, 28, .28);
                color: var(--brand-ink)
            }

            .gc-title {
                font-size: .875rem;
                font-weight: 700;
                line-height: 1.3
            }

            .gc-sub {
                margin-top: .125rem;
                font-size: .75rem;
                color: var(--m)
            }

            .gc-empty {
                display: flex;
                flex: 1;
                align-items: center;
                justify-content: center;
                min-height: 16rem;
                padding: 1.5rem;
                font-size: .875rem;
                color: var(--m)
            }

            .gc-body {
                flex: 1;
                padding: 1.25rem 1rem .5rem
            }

            .gc-chart {
                display: flex;
                height: 220px
            }

            .gc-yaxis {
                position: relative;
                flex: none;
                width: 2.75rem
            }

            .gc-tick {
                position: absolute;
                right: .5rem;
                transform: translateY(50%);
                font-size: .625rem;
                color: var(--m);
                font-variant-numeric: tabular-nums
            }

            .gc-plot {
                position: relative;
                flex: 1;
                border-bottom: 1px solid var(--axis);
                border-left: 1px solid var(--axis)
            }

            .gc-grid {
                position: absolute;
                left: 0;
                right: 0;
                border-top: 1px solid var(--grid)
            }

            .gc-cols {
                position: absolute;
                inset: 0;
                display: flex
            }

            .gc-slot {
                position: relative;
                flex: 1;
                height: 100%
            }

            .gc-bar {
                position: absolute;
                left: 16%;
                right: 16%;
                bottom: 0
            }

            .gc-actual {
                position: absolute;
                left: 0;
                right: 0;
                bottom: 0;
                border-radius: 3px 3px 0 0
            }

            .gc-proj {
                position: absolute;
                left: 0;
                right: 0;
                top: 0;
                border: 2px dashed;
                border-bottom: 0;
                border-radius: 3px 3px 0 0
            }

            .gc-lbl {
                position: absolute;
                bottom: 100%;
                left: 50%;
                transform: translateX(-50%);
                padding-bottom: 3px;
                white-space: nowrap;
                text-align: center
            }

            .gc-val {
                font-size: .75rem;
                font-weight: 800;
                line-height: 1.25;
                font-variant-numeric: tabular-nums
            }

            .gc-note {
                font-size: .625rem;
                line-height: 1.25;
                color: var(--m)
            }

            .gc-xaxis {
                display: flex;
                margin-left: 2.75rem;
                padding-top: .4rem
            }

            .gc-xaxis div {
                flex: 1;
                text-align: center;
                font-size: .75rem;
                font-weight: 600;
                color: var(--ink2)
            }

            .gc-legend {
                display: flex;
                justify-content: center;
                gap: 1rem;
                padding: .6rem 0 .25rem;
                font-size: .6875rem;
                color: var(--m)
            }

            .gc-legend span {
                display: inline-flex;
                align-items: center;
                gap: .35rem
            }

            .gc-legend i {
                display: inline-block;
                width: .75rem;
                height: .75rem;
                border-radius: 2px
            }

            .gc-legend i.dash {
                border: 2px dashed
            }

            .gc-foot {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: .75rem;
                padding: .75rem 1rem;
                border-top: 1px solid var(--line);
                border-radius: 0 0 .75rem .75rem;
                background: rgba(255, 184, 28, .08)
            }

            .gc-foot-label {
                font-size: .6875rem;
                font-weight: 700;
                letter-spacing: .05em;
                text-transform: uppercase;
                color: var(--brand-ink)
            }

            .gc-foot-basis {
                margin-top: .15rem;
                font-size: .6875rem;
                color: var(--m)
            }

            .gc-trend {
                display: flex;
                flex: none;
                align-items: center;
                gap: .5rem;
                font-size: 1.875rem;
                font-weight: 800;
                line-height: 1;
                font-variant-numeric: tabular-nums
            }

            .gc-trend-ico {
                display: grid;
                place-items: center;
                width: 1.75rem;
                height: 1.75rem;
                border-radius: 999px
            }

            .gc-trend-ico.good {
                background: rgba(22, 163, 74, .14);
                color: #15803d
            }

            .gc-trend-ico.bad {
                background: rgba(220, 38, 38, .14);
                color: #b91c1c
            }

            .dark .gc-trend-ico.good {
                color: #4ade80
            }

            .dark .gc-trend-ico.bad {
                color: #f87171
            }
        </style>

        {{-- header --}}
        <div class="gc-head">
            <span class="gc-icon">
                <x-filament::icon :icon="$icon" style="width: 1.25rem; height: 1.25rem;" />
            </span>

            <div style="min-width: 0;">
                <div class="gc-title">{{ $title }}</div>
                @if ($subtitle)
                    <div class="gc-sub">{{ $subtitle }}</div>
                @endif
            </div>
        </div>

        @if ($empty)
            <div class="gc-empty">No data for this selection.</div>
        @else
            <div class="gc-body">
                <div class="gc-chart">
                    {{-- y axis --}}
                    <div class="gc-yaxis">
                        @foreach ($ticks as $tick)
                            <span class="gc-tick" style="bottom: {{ $tick['pct'] }}%;">{{ $tick['label'] }}</span>
                        @endforeach
                    </div>

                    {{-- plot --}}
                    <div class="gc-plot">
                        @foreach ($ticks as $tick)
                            @if ($tick['pct'] > 0)
                                <div class="gc-grid" style="bottom: {{ $tick['pct'] }}%;"></div>
                            @endif
                        @endforeach

                        <div class="gc-cols">
                            @foreach ($bars as $bar)
                                <div class="gc-slot"
                                    title="{{ $bar['year'] }}: {{ $bar['value'] }}{{ $bar['notes'] ? ' (' . implode(', ', $bar['notes']) . ')' : '' }}">
                                    <div class="gc-bar" style="height: {{ $bar['total_pct'] }}%;">

                                        {{-- value + notes above the bar --}}
                                        <div class="gc-lbl">
                                            <div class="gc-val">{{ $bar['value'] }}</div>
                                            @foreach ($bar['notes'] as $note)
                                                <div class="gc-note">{{ $note }}</div>
                                            @endforeach
                                        </div>

                                        {{-- actual (the only coloured part of the card) --}}
                                        <div class="gc-actual"
                                            style="height: {{ $bar['actual_share'] }}%; background: {{ $color }};">
                                        </div>

                                        {{-- projected part: lighter tint, dashed outline --}}
                                        @if ($bar['actual_share'] < 100)
                                            <div class="gc-proj"
                                                style="bottom: {{ $bar['actual_share'] }}%; background: {{ $color }}33; border-color: {{ $color }};">
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- x axis --}}
                <div class="gc-xaxis">
                    @foreach ($bars as $bar)
                        <div>{{ $bar['year'] }}</div>
                    @endforeach
                </div>

                @if ($hasProjection)
                    <div class="gc-legend">
                        <span><i style="background: {{ $color }};"></i>Actual</span>
                        <span><i class="dash"
                                style="background: {{ $color }}33; border-color: {{ $color }};"></i>Projection</span>
                    </div>
                @endif
            </div>

            {{-- average annual change --}}
            @php
                $bad = $growth !== null && ($lowerIsBetter ? $growth > 0 : $growth < 0);
                $growthTooltip = 'Average of the percentage changes between consecutive years shown. Comparisons without a positive prior-year value are skipped.'
                    . ($basis ? " {$basis}." : '');
            @endphp

            <div class="gc-foot">
                <div style="min-width: 0;">
                    <div class="gc-foot-label">
                        Average annual change
                    </div>
                    @if ($basis)
                        <div class="gc-foot-basis">{{ $basis }}@if ($asOf)
                                · as of {{ $asOf }}
                            @endif
                        </div>
                    @endif
                </div>

                <div class="gc-trend"
                    @if ($growth !== null)
                        tabindex="0"
                        x-data
                        x-tooltip="@js($growthTooltip)"
                        aria-label="{{ $growth > 0 ? '+' : '' }}{{ $growth }}%. {{ $growthTooltip }}"
                    @endif
                >
                    @if ($growth === null)
                        —
                    @else
                        <span class="gc-trend-ico {{ $bad ? 'bad' : 'good' }}">
                            <x-filament::icon :icon="$growth < 0 ? 'heroicon-m-arrow-trending-down' : 'heroicon-m-arrow-trending-up'" style="width: 1.1rem; height: 1.1rem;" />
                        </span>
                        <span>{{ abs($growth) }}%</span>
                    @endif
                </div>
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
