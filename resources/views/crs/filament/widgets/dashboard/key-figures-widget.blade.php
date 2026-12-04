<x-filament-widgets::widget>
    <div class="kpi">
        <style>
            .kpi {
                --brand: #FFB81C;
                --brand-ink: #8A5A00;
                --ink2: #4b5563;
                --m: #6b7280;
                --line: #e5e7eb;
                --track: #f3f4f6;
                container-type: inline-size
            }

            .dark .kpi {
                --brand-ink: #FFB81C;
                --ink2: #9ca3af;
                --m: #9ca3af;
                --line: rgba(255, 255, 255, .1);
                --track: rgba(255, 255, 255, .08)
            }

            .kpi-head {
                display: flex;
                align-items: baseline;
                justify-content: space-between;
                gap: .5rem;
                margin-bottom: .25rem
            }

            .kpi-title {
                font-size: .8125rem;
                font-weight: 700;
                letter-spacing: .02em
            }

            .kpi-note {
                font-size: .6875rem;
                color: var(--m)
            }

            .kpi-group {
                margin-top: .75rem
            }

            .kpi-group-label {
                display: flex;
                align-items: center;
                gap: .6rem;
                margin-bottom: .5rem;
                font-size: .6875rem;
                font-weight: 700;
                letter-spacing: .08em;
                text-transform: uppercase;
                color: var(--m)
            }

            .kpi-group-label::after {
                content: '';
                flex: 1;
                height: 1px;
                background: var(--line)
            }

            .kpi-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: .75rem
            }

            .kpi-card {
                position: relative;
                display: flex;
                flex-direction: column;
                gap: .3rem;
                min-width: 0;
                overflow: hidden;
                padding: .85rem .9rem;
                border-radius: .75rem;
                background: #fff;
                color: #030712;
                box-shadow: 0 1px 2px rgba(0, 0, 0, .05), 0 0 0 1px rgba(3, 7, 18, .05);
                transition: transform .15s, box-shadow .15s
            }

            .dark .kpi-card {
                background: #111827;
                color: #fff;
                box-shadow: 0 0 0 1px rgba(255, 255, 255, .1)
            }

            .kpi-card.is-hero {
                border-top: 3px solid var(--brand)
            }

            .kpi-card:hover {
                transform: translateY(-1px);
                box-shadow: 0 6px 16px rgba(0, 0, 0, .08), 0 0 0 1px rgba(3, 7, 18, .06)
            }

            .dark .kpi-card:hover {
                box-shadow: 0 6px 16px rgba(0, 0, 0, .4), 0 0 0 1px rgba(255, 255, 255, .15)
            }

            .kpi-top {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: .5rem
            }

            .kpi-icon {
                display: grid;
                place-items: center;
                flex: none;
                width: 2.25rem;
                height: 2.25rem;
                border-radius: .6rem;
                background: rgba(255, 184, 28, .18);
                color: var(--brand-ink)
            }

            .kpi-trend {
                display: inline-flex;
                align-items: center;
                gap: .15rem;
                padding: .1rem .45rem;
                border-radius: 999px;
                font-size: .6875rem;
                font-weight: 700;
                line-height: 1.5;
                font-variant-numeric: tabular-nums
            }

            .kpi-trend.up {
                background: rgba(22, 163, 74, .12);
                color: #15803d
            }

            .kpi-trend.down {
                background: rgba(220, 38, 38, .12);
                color: #b91c1c
            }

            .kpi-trend.flat {
                background: rgba(107, 114, 128, .14);
                color: var(--m)
            }

            .dark .kpi-trend.up {
                color: #4ade80
            }

            .dark .kpi-trend.down {
                color: #f87171
            }

            .kpi-label {
                margin-top: .15rem;
                font-size: .6875rem;
                font-weight: 700;
                letter-spacing: .05em;
                text-transform: uppercase;
                color: var(--m)
            }

            .kpi-value {
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
                font-size: 1.375rem;
                font-weight: 800;
                line-height: 1.15;
                font-variant-numeric: tabular-nums
            }

            .kpi-card.has-efficiency-metrics {
                container-type: inline-size;
            }

            .kpi-efficiency {
                display: grid;
                gap: .5rem;
                margin-top: .2rem;
            }

            .kpi-efficiency-item {
                display: flex;
                flex-direction: column;
                gap: .2rem;
                min-width: 0;
            }

            .kpi-efficiency-item + .kpi-efficiency-item {
                padding-block-start: .5rem;
                border-block-start: 1px solid var(--line);
            }

            .kpi-efficiency-label {
                color: var(--ink2);
                font-size: .75rem;
                font-weight: 600;
                line-height: 1.25;
            }

            .kpi-efficiency .kpi-value {
                font-size: clamp(1.25rem, 8cqi, 1.75rem);
                white-space: normal;
                overflow-wrap: anywhere;
            }

            @container (min-width: 14rem) {
                .kpi-efficiency {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    column-gap: .65rem;
                }

                .kpi-efficiency-item + .kpi-efficiency-item {
                    padding-block-start: 0;
                    padding-inline-start: .65rem;
                    border-block-start: 0;
                    border-inline-start: 1px solid var(--line);
                }

                .kpi-efficiency-label {
                    min-block-size: 2.5em;
                }
            }

            .kpi-sub {
                font-size: .75rem;
                line-height: 1.35;
                color: var(--m)
            }

            .kpi-split {
                display: flex;
                height: 6px;
                margin-top: .25rem;
                overflow: hidden;
                border-radius: 999px;
                background: var(--track)
            }

            .kpi-split span {
                display: block;
                height: 100%
            }

            .kpi-cash {
                background: var(--brand)
            }

            .kpi-kind {
                background: var(--ink2)
            }

            .kpi-legend {
                display: flex;
                flex-wrap: wrap;
                gap: 0 .75rem
            }

            .kpi-legend i {
                display: inline-block;
                width: .5rem;
                height: .5rem;
                margin-right: .3rem;
                border-radius: 999px
            }

            .kpi-empty {
                padding: 1rem;
                border-radius: .75rem;
                font-size: .875rem;
                color: var(--m);
                background: var(--track)
            }

            @container (min-width: 44rem)

                {
                .kpi-grid {
                    grid-template-columns: repeat(4, minmax(0, 1fr));
                    gap: 1rem
                }

                .kpi-card {
                    padding: 1rem 1.1rem
                }

                .kpi-value {
                    font-size: 1.75rem
                }
            }

            @container (max-width: 22rem)

                {
                .kpi-value {
                    font-size: 1.2rem
                }
            }
        </style>

        <div class="kpi-head">
            <div class="kpi-title">Key figures</div>

            @if ($prevLabel)
                <div class="kpi-note">▲▼ change vs {{ $prevLabel }}</div>
            @endif
        </div>

        @if (empty($groups))
            <div class="kpi-empty">Key figures are unavailable right now.</div>
        @else
            @foreach ($groups as $group)
                <div class="kpi-group">
                    <div class="kpi-group-label">{{ $group['title'] }}</div>

                    <div class="kpi-grid">
                        @foreach ($group['cards'] as $card)
                            @php($t = $card['trend'] ?? null)

                            <div @class(['kpi-card', 'is-hero' => !empty($card['hero']), 'has-efficiency-metrics' => isset($card['metrics'])])
                                title="{{ $card['hint'] }}">
                                <div class="kpi-top">
                                    <span class="kpi-icon">
                                        <x-filament::icon :icon="$card['icon']" style="width: 1.25rem; height: 1.25rem;" />
                                    </span>

                                    @if ($t !== null)
                                        <span class="kpi-trend {{ $t > 0 ? 'up' : ($t < 0 ? 'down' : 'flat') }}"
                                            title="vs {{ $prevLabel }}">
                                            {{ $t > 0 ? '▲' : ($t < 0 ? '▼' : '•') }} {{ abs($t) }}%
                                        </span>
                                    @endif
                                </div>

                                <div class="kpi-label">{{ $card['label'] }}</div>

                                @if (isset($card['metrics']))
                                    <dl class="kpi-efficiency">
                                        @foreach ($card['metrics'] as $metric)
                                            <div class="kpi-efficiency-item">
                                                <dt class="kpi-efficiency-label">{{ $metric['label'] }}</dt>
                                                <dd class="kpi-value">{{ $metric['value'] }}</dd>
                                                <dd class="kpi-sub">{{ $metric['description'] }}</dd>
                                                @if (isset($metric['trend']))
                                                    <dd class="kpi-note">{{ sprintf('%+d%%', $metric['trend']) }} vs {{ $prevLabel }}</dd>
                                                @endif
                                            </div>
                                        @endforeach
                                    </dl>
                                @else
                                    <div class="kpi-value" title="{{ $card['exact'] }}">{{ $card['value'] }}</div>
                                @endif

                                @if (!empty($card['split']))
                                    <div class="kpi-split" role="img"
                                        aria-label="Cash {{ $card['split']['cash'] }} percent, in-kind {{ $card['split']['inkind'] }} percent">
                                        <span class="kpi-cash" style="width: {{ $card['split']['cash'] }}%;"></span>
                                        <span class="kpi-kind" style="width: {{ $card['split']['inkind'] }}%;"></span>
                                    </div>

                                    <div class="kpi-sub kpi-legend">
                                        <span><i class="kpi-cash"></i>Cash {{ $card['split']['cash'] }}%</span>
                                        <span><i class="kpi-kind"></i>In-kind {{ $card['split']['inkind'] }}%</span>
                                    </div>
                                @elseif (!empty($card['sub']))
                                    <div class="kpi-sub">{{ $card['sub'] }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        @endif
    </div>
</x-filament-widgets::widget>
