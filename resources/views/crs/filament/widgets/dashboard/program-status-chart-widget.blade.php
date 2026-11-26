<x-filament-widgets::widget style="height: 100%;">
    <div class="sp" x-data="{ active: null }">
        <style>
            .sp {
                --brand: #FFB81C;
                --brand-ink: #8A5A00;
                --m: #6b7280;
                --line: #e5e7eb;
                --hover: #f9fafb;
                --track: #f3f4f6;
                container-type: inline-size;
                display: flex;
                flex-direction: column;
                height: 100%;
                border-radius: .75rem;
                background: #fff;
                color: #030712;
                box-shadow: 0 1px 2px rgba(0, 0, 0, .05), 0 0 0 1px rgba(3, 7, 18, .05)
            }

            .dark .sp {
                --brand-ink: #FFB81C;
                --m: #9ca3af;
                --line: rgba(255, 255, 255, .1);
                --hover: rgba(255, 255, 255, .05);
                --track: rgba(255, 255, 255, .07);
                background: #111827;
                color: #fff;
                box-shadow: 0 0 0 1px rgba(255, 255, 255, .1)
            }

            .sp-head {
                display: flex;
                align-items: center;
                gap: .75rem;
                min-height: 4.5rem;
                padding: .75rem 1rem;
                border-top: 4px solid var(--brand);
                border-radius: .75rem .75rem 0 0;
                background: rgba(255, 184, 28, .12)
            }

            .sp-icon {
                display: grid;
                place-items: center;
                flex: none;
                width: 2.25rem;
                height: 2.25rem;
                border-radius: .6rem;
                background: rgba(255, 184, 28, .28);
                color: var(--brand-ink)
            }

            .sp-title {
                font-size: .875rem;
                font-weight: 700;
                line-height: 1.3
            }

            .sp-sub {
                margin-top: .125rem;
                font-size: .75rem;
                color: var(--m)
            }

            .sp-empty {
                display: flex;
                flex: 1;
                align-items: center;
                justify-content: center;
                min-height: 16rem;
                padding: 1.5rem;
                font-size: .875rem;
                color: var(--m)
            }

            .sp-body {
                display: flex;
                flex: 1;
                flex-direction: column;
                justify-content: center;
                gap: 1rem;
                padding: 1.25rem 1rem
            }

            .sp-donut {
                position: relative;
                width: 8.5rem;
                height: 8.5rem;
                margin: 0 auto;
                flex: none
            }

            .sp-donut svg {
                display: block;
                width: 100%;
                height: 100%
            }

            .sp-ring {
                stroke: var(--track)
            }

            .sp-slice {
                cursor: pointer;
                transition: opacity .15s
            }

            .sp-slice.is-faded {
                opacity: .25
            }

            .sp-center {
                position: absolute;
                inset: 0;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                padding: 0 1.6rem;
                text-align: center;
                pointer-events: none
            }

            .sp-big {
                font-size: 1.25rem;
                font-weight: 800;
                line-height: 1.15;
                font-variant-numeric: tabular-nums
            }

            .sp-small {
                font-size: .6875rem;
                line-height: 1.35;
                color: var(--m)
            }

            .sp-cname {
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
                font-size: .6875rem;
                font-weight: 700;
                line-height: 1.25
            }

            .sp-list {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: .125rem .5rem;
                margin: 0;
                padding: 0;
                list-style: none
            }

            .sp-row {
                display: flex;
                align-items: center;
                gap: .5rem;
                min-width: 0;
                padding: .3rem .5rem;
                border-radius: .5rem;
                outline: none;
                transition: background .15s
            }

            .sp-row:hover,
            .sp-row.is-active {
                background: var(--hover)
            }

            .sp-row:focus-visible {
                box-shadow: 0 0 0 2px var(--brand)
            }

            .sp-dot {
                flex: none;
                width: .625rem;
                height: .625rem;
                border-radius: 999px;
                background: var(--c);
                box-shadow: inset 0 0 0 1px rgba(0, 0, 0, .1)
            }

            .sp-name {
                flex: 1;
                min-width: 0;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
                font-size: .8125rem;
                font-weight: 600
            }

            .sp-num {
                flex: none;
                font-size: .8125rem;
                font-weight: 800;
                font-variant-numeric: tabular-nums
            }

            .sp-foot {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                border-top: 1px solid var(--line);
                border-radius: 0 0 .75rem .75rem;
                background: rgba(255, 184, 28, .08)
            }

            .sp-tile {
                display: flex;
                flex-direction: column;
                align-items: center;
                gap: .05rem;
                padding: .6rem .4rem;
                text-align: center
            }

            .sp-tile+.sp-tile {
                border-left: 1px solid var(--line)
            }

            .sp-tile strong {
                display: inline-flex;
                align-items: center;
                gap: .35rem;
                font-size: 1.125rem;
                font-weight: 800;
                line-height: 1.25;
                font-variant-numeric: tabular-nums
            }

            .sp-tile strong svg {
                color: var(--brand-ink)
            }

            .sp-tile span {
                font-size: .625rem;
                font-weight: 700;
                letter-spacing: .04em;
                text-transform: uppercase;
                color: var(--m)
            }

            @container (max-width: 19rem)

                {
                .sp-list {
                    grid-template-columns: minmax(0, 1fr)
                }
            }
        </style>

        {{-- header --}}
        <div class="sp-head">
            <span class="sp-icon">
                <x-filament::icon icon="heroicon-o-clipboard-document-list" style="width: 1.25rem; height: 1.25rem;" />
            </span>

            <div style="min-width: 0;">
                <div class="sp-title">{{ $title }}</div>
                <div class="sp-sub">{{ $subtitle }}</div>
            </div>
        </div>

        @if ($empty)
            <div class="sp-empty">No programs for this selection.</div>
        @else
            <div class="sp-body">

                {{-- donut --}}
                <div class="sp-donut">
                    <svg viewBox="0 0 42 42" role="img" aria-label="Programs by status">
                        <circle class="sp-ring" cx="21" cy="21" r="15.9155" fill="none"
                            stroke-width="5"></circle>

                        <g transform="rotate(-90 21 21)">
                            @foreach ($slices as $i => $slice)
                                <circle class="sp-slice" cx="21" cy="21" r="15.9155" fill="none"
                                    stroke-width="5" pathLength="100" stroke="{{ $slice['color'] }}"
                                    stroke-dasharray="{{ $slice['len'] }} {{ 100 - $slice['len'] }}"
                                    stroke-dashoffset="{{ -$slice['start'] }}"
                                    :class="{ 'is-faded': active !== null && active !== {{ $i }} }"
                                    @mouseenter="active = {{ $i }}" @mouseleave="active = null"></circle>
                            @endforeach
                        </g>
                    </svg>

                    <div class="sp-center">
                        <div x-show="active === null">
                            <div class="sp-big">{{ $total }}</div>
                            <div class="sp-small">{{ $totalWord }}</div>
                        </div>

                        @foreach ($slices as $i => $slice)
                            <div x-show="active === {{ $i }}" x-cloak>
                                <div class="sp-cname">{{ $slice['label'] }}</div>
                                <div class="sp-big">{{ $slice['count'] }}</div>
                                <div class="sp-small">{{ $slice['pct'] }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- legend --}}
                <ul class="sp-list">
                    @foreach ($slices as $i => $slice)
                        <li class="sp-row" tabindex="0"
                            title="{{ $slice['label'] }} · {{ $slice['count'] }} programs · {{ $slice['pct'] }} of programs in this view"
                            :class="{ 'is-active': active === {{ $i }} }"
                            style="--c: {{ $slice['color'] }};" @mouseenter="active = {{ $i }}"
                            @mouseleave="active = null" @focus="active = {{ $i }}" @blur="active = null">
                            <span class="sp-dot"></span>
                            <span class="sp-name">{{ $slice['label'] }}</span>
                            <span class="sp-num">{{ $slice['count'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- key counts --}}
            <div class="sp-foot">
                @foreach ($tiles as $tile)
                    <div class="sp-tile" title="{{ $tile['hint'] }}">
                        <strong>
                            <x-filament::icon :icon="$tile['icon']" style="width: 1.125rem; height: 1.125rem;" />
                            {{ $tile['value'] }}
                        </strong>
                        <span>{{ $tile['label'] }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
