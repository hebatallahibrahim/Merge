<x-filament-widgets::widget style="height: 100%;">
    <div class="cbc" data-dashboard-sector-fund="{{ $fund }}" wire:loading.class="is-loading" wire:target="setFund" x-data="{
        active: null,
        tipX: 0,
        tipY: 0,
        track(e) {
            const r = this.$root.getBoundingClientRect();
            this.tipX = Math.max(8, Math.min(e.clientX - r.left + 14, r.width - 252));
            this.tipY = e.clientY - r.top + 16;
        },
        anchor(el) {
            const r = this.$root.getBoundingClientRect();
            const b = el.getBoundingClientRect();
            this.tipX = Math.max(8, Math.min(b.left - r.left + 16, r.width - 252));
            this.tipY = b.bottom - r.top + 6;
        },
    }">
        <style>
            .cbc {
                --m: #6b7280;
                --line: #e5e7eb;
                --hover: #f9fafb;
                --track: #f3f4f6;
                position: relative;
                z-index: 0;
                container-type: inline-size;
                display: flex;
                flex-direction: column;
                height: 100%;
                border-radius: .75rem;
                background: #fff;
                color: #030712;
                box-shadow: 0 1px 2px rgba(0, 0, 0, .05), 0 0 0 1px rgba(3, 7, 18, .05)
            }

            .dark .cbc {
                --m: #9ca3af;
                --line: rgba(255, 255, 255, .1);
                --hover: rgba(255, 255, 255, .05);
                --track: rgba(255, 255, 255, .07);
                background: #111827;
                color: #fff;
                box-shadow: 0 0 0 1px rgba(255, 255, 255, .1)
            }

            /* Raise the tooltip above nearby cards and keep it below the sticky topbar. */
            .cbc:hover,
            .cbc:focus-within {
                z-index: 10
            }

            .cbc.is-loading .cbc-main,
            .cbc.is-loading .cbc-empty {
                opacity: .5;
                transition: opacity .15s
            }

            .cbc-head {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: space-between;
                gap: .5rem .75rem;
                padding: .6rem 1rem;
                min-height: 4rem;
                border-radius: .75rem .75rem 0 0
            }

            .cbc-head-text {
                flex: 1 1 11rem;
                min-width: 0
            }

            .cbc-title {
                font-size: .875rem;
                font-weight: 700;
                line-height: 1.3
            }

            .cbc-sub {
                margin-top: .125rem;
                font-size: .75rem;
                color: var(--m)
            }

            .cbc-empty {
                display: flex;
                flex: 1;
                align-items: center;
                justify-content: center;
                min-height: 16rem;
                padding: 1.5rem;
                font-size: .875rem;
                color: var(--m)
            }

            .cbc-seg {
                display: inline-flex;
                flex: none;
                gap: 2px;
                padding: 2px;
                border-radius: .6rem;
                background: rgba(3, 7, 18, .07)
            }

            .dark .cbc-seg {
                background: rgba(255, 255, 255, .1)
            }

            .cbc-seg button {
                padding: .25rem .65rem;
                border-radius: .45rem;
                font-size: .75rem;
                font-weight: 600;
                line-height: 1.2;
                color: var(--m);
                cursor: pointer;
                transition: background .15s, color .15s
            }

            .cbc-seg button:hover {
                color: inherit
            }

            .cbc-seg button:focus-visible {
                outline: 2px solid #FFB81C;
                outline-offset: 1px
            }

            .cbc-seg button.is-on {
                background: #fff;
                color: #030712;
                box-shadow: 0 1px 2px rgba(0, 0, 0, .15)
            }

            .dark .cbc-seg button.is-on {
                background: #374151;
                color: #fff
            }

            .cbc-main {
                display: flex;
                flex: 1;
                flex-direction: column;
                gap: 1rem;
                padding: 1rem
            }

            .cbc-donut {
                position: relative;
                width: 11rem;
                height: 11rem;
                margin: 0 auto;
                flex: none
            }

            .cbc-donut svg {
                display: block;
                width: 100%;
                height: 100%
            }

            .cbc-ring {
                stroke: var(--track)
            }

            .cbc-slice {
                cursor: pointer;
                transition: opacity .15s
            }

            .cbc-slice.is-faded {
                opacity: .25 !important
            }

            .cbc-center {
                position: absolute;
                inset: 0;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                padding: 0 2.3rem;
                text-align: center;
                pointer-events: none
            }

            .cbc-big {
                font-size: 1.125rem;
                font-weight: 800;
                line-height: 1.25
            }

            .cbc-small {
                font-size: .6875rem;
                line-height: 1.35;
                color: var(--m)
            }

            .cbc-small b {
                font-weight: 700;
                color: inherit
            }

            .cbc-cname {
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
                margin-bottom: .1rem;
                font-size: .6875rem;
                font-weight: 700;
                line-height: 1.25
            }

            .cbc-list {
                display: flex;
                flex: 1;
                min-width: 0;
                flex-direction: column;
                gap: .0625rem;
                margin: 0;
                padding: 0;
                list-style: none
            }

            .cbc-row {
                display: flex;
                align-items: flex-start;
                gap: .625rem;
                padding: .3rem .5rem;
                border-radius: .5rem;
                outline: none;
                transition: background .15s
            }

            .cbc-row:hover,
            .cbc-row.is-active {
                background: var(--hover)
            }

            .cbc-row:focus-visible {
                box-shadow: 0 0 0 2px var(--c)
            }

            .cbc-row.is-selected {
                box-shadow: inset 3px 0 0 var(--c)
            }

            .cbc-dot {
                flex: none;
                width: .625rem;
                height: .625rem;
                margin-top: .3rem;
                border-radius: 999px;
                background: var(--c)
            }

            .cbc-rbody {
                flex: 1;
                min-width: 0
            }

            .cbc-top {
                display: flex;
                align-items: baseline;
                justify-content: space-between;
                gap: .5rem
            }

            .cbc-name {
                min-width: 0;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
                font-size: .8125rem;
                font-weight: 600
            }

            .cbc-row.is-selected .cbc-name {
                font-weight: 800
            }

            .cbc-pct {
                flex: none;
                font-size: .8125rem;
                font-weight: 800;
                font-variant-numeric: tabular-nums
            }

            .cbc-meta {
                display: flex;
                flex-wrap: wrap;
                gap: 0 .35rem;
                font-size: .6875rem;
                line-height: 1.35;
                color: var(--m)
            }

            .cbc-bar {
                height: .25rem;
                margin-top: .25rem;
                overflow: hidden;
                border-radius: 999px;
                background: var(--line)
            }

            .cbc-bar > span {
                display: block;
                height: 100%;
                border-radius: inherit;
                background: var(--c)
            }

            .cbc-foot {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                border-top: 1px solid var(--line);
                border-radius: 0 0 .75rem .75rem;
                background: rgba(255, 184, 28, .08)
            }

            .cbc-foot>div {
                padding: .5rem;
                text-align: center
            }

            .cbc-foot>div+div {
                border-left: 1px solid var(--line)
            }

            .cbc-foot span {
                display: block;
                font-size: .625rem;
                font-weight: 700;
                letter-spacing: .04em;
                text-transform: uppercase;
                color: var(--m)
            }

            .cbc-foot strong {
                display: block;
                margin-top: .05rem;
                font-size: 1rem;
                font-weight: 800;
                line-height: 1.25
            }

            .cbc-tip {
                display: none;
                position: absolute;
                z-index: 40;
                width: 15.5rem;
                padding: .6rem .7rem;
                border-radius: .6rem;
                background: #111827;
                color: #fff;
                font-size: .75rem;
                box-shadow: 0 8px 24px rgba(0, 0, 0, .28);
                pointer-events: none
            }

            .cbc-tip.is-open {
                display: block
            }

            .dark .cbc-tip {
                background: #f9fafb;
                color: #111827
            }

            .cbc-tip-title {
                margin-bottom: .35rem;
                font-size: .6875rem;
                font-weight: 700;
                letter-spacing: .04em;
                text-transform: uppercase;
                opacity: .7
            }

            .cbc-tip-row {
                display: flex;
                align-items: baseline;
                gap: .5rem;
                padding: .12rem 0
            }

            .cbc-tip-row .n {
                flex: 1;
                min-width: 0;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap
            }

            .cbc-tip-row .a {
                opacity: .7;
                font-variant-numeric: tabular-nums
            }

            .cbc-tip-row .p {
                width: 2.4rem;
                text-align: right;
                font-weight: 800;
                font-variant-numeric: tabular-nums
            }

            .cbc-tip-more {
                margin-top: .25rem;
                opacity: .7
            }

            /* the card's own width decides the layout */
            @container (min-width: 34rem)

                {
                .cbc-main {
                    flex-direction: row;
                    align-items: center;
                    gap: 1.5rem;
                    padding: 1rem 1.25rem
                }

                .cbc-donut {
                    width: 12rem;
                    height: 12rem;
                    margin: 0
                }

                .cbc-center {
                    padding: 0 2.4rem
                }
            }

            /* very wide card: two list columns (1-4 left, 5-7 right), so the donut sets the height */
            @container (min-width: 56rem)

                {
                .cbc-list {
                    display: grid;
                    grid-auto-flow: column;
                    grid-template-rows: repeat(var(--rows, 4), auto);
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    gap: .0625rem 1.5rem;
                    align-content: center
                }
            }
        </style>

        {{-- header + All / Cash / In-kind switch --}}
        <div class="cbc-head" style="background: {{ $accent }}1F; border-top: 4px solid {{ $accent }};">
            <div class="cbc-head-text">
                <div class="cbc-title">{{ $title }}</div>
                <div class="cbc-sub">{{ $copy['subtitle'] }}</div>
            </div>

            <div class="cbc-seg" role="group" aria-label="Fund type">
                @foreach ($funds as $opt)
                    <button type="button" class="{{ $fund === $opt['key'] ? 'is-on' : '' }}"
                        aria-pressed="{{ $fund === $opt['key'] ? 'true' : 'false' }}"
                        wire:click="setFund('{{ $opt['key'] }}')">{{ $opt['label'] }}</button>
                @endforeach
            </div>
        </div>

        @if ($empty)
            <div class="cbc-empty">{{ $copy['empty'] }}</div>
            @isset($total)
                <div class="cbc-foot">
                    <div><span>{{ $copy['tile'] }}</span><strong>{{ $total }}</strong></div>
                    <div><span>Projects</span><strong>{{ $totalPrograms }}</strong></div>
                    <div><span>Beneficiaries</span><strong>{{ $totalBeneficiaries }}</strong></div>
                </div>
            @endisset
        @else
            <div class="cbc-main">

                {{-- donut --}}
                <div class="cbc-donut">
                    <svg viewBox="0 0 42 42" role="img" aria-label="{{ $copy['total'] }} by sector">
                        <circle class="cbc-ring" cx="21" cy="21" r="15.9155" fill="none"
                            stroke-width="5"></circle>

                        <g transform="rotate(-90 21 21)">
                            @foreach ($slices as $i => $slice)
                                <circle class="cbc-slice" cx="21" cy="21" r="15.9155" fill="none"
                                    stroke-width="5" pathLength="100" stroke="{{ $slice['color'] }}"
                                    stroke-dasharray="{{ $slice['len'] }} {{ 100 - $slice['len'] }}"
                                    stroke-dashoffset="{{ -$slice['start'] }}"
                                    style="opacity: {{ $slice['dim'] ? '0.3' : '1' }};"
                                    :class="{ 'is-faded': active !== null && active !== {{ $i }} }"
                                    @mouseenter="active = {{ $i }}" @mousemove="track($event)"
                                    @mouseleave="active = null"></circle>
                            @endforeach
                        </g>
                    </svg>

                    <div class="cbc-center">
                        {{-- resting: totals --}}
                        <div x-show="active === null">
                            <div class="cbc-big">{{ $total }}</div>
                            <div class="cbc-small">{{ $copy['total'] }}</div>
                            <div class="cbc-small"><b>{{ $totalPrograms }}</b> {{ $totalProgramsWord }}</div>
                            <div class="cbc-small"><b>{{ $totalBeneficiaries }}</b> beneficiaries</div>
                        </div>

                        {{-- hovering a slice: that sector --}}
                        @foreach ($slices as $i => $slice)
                            <div x-show="active === {{ $i }}" x-cloak>
                                <div class="cbc-cname">{{ $slice['name'] }}</div>
                                <div class="cbc-big" style="color: {{ $slice['color'] }};">{{ $slice['amount'] }}
                                </div>
                                <div class="cbc-small"><b>{{ $slice['pct'] }}</b> {{ $copy['of'] }}</div>
                                <div class="cbc-small"><b>{{ $slice['programs'] }}</b> {{ $slice['programsWord'] }}
                                </div>
                                <div class="cbc-small"><b>{{ $slice['beneficiaries'] }}</b> beneficiaries</div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- details --}}
                <ul class="cbc-list" style="--rows: {{ (int) ceil(count($slices) / 2) }};">
                    @foreach ($slices as $i => $slice)
                        <li class="cbc-row {{ $slice['selected'] ? 'is-selected' : '' }}"
                            :class="{ 'is-active': active === {{ $i }} }" tabindex="0"
                            style="--c: {{ $slice['color'] }};{{ $slice['dim'] ? ' opacity: .55;' : '' }}"
                            @mouseenter="active = {{ $i }}" @mousemove="track($event)"
                            @mouseleave="active = null" @focus="active = {{ $i }}; anchor($el)"
                            @blur="active = null">
                            <span class="cbc-dot"></span>

                            <div class="cbc-rbody">
                                <div class="cbc-top">
                                    <span class="cbc-name" title="{{ $slice['name'] }}">{{ $slice['name'] }}</span>
                                    <span class="cbc-pct" title="{{ $slice['pct'] }} {{ $copy['of'] }}">{{ $slice['pct'] }}</span>
                                </div>

                                <div class="cbc-meta">
                                    <span>{{ $slice['amount'] }}</span>
                                    <span>·</span>
                                    <span>{{ $slice['programs'] }} {{ $slice['programsWord'] }}</span>
                                    <span>·</span>
                                    <span>{{ $slice['beneficiaries'] }} beneficiaries</span>
                                </div>
                                <div class="cbc-bar" aria-hidden="true">
                                    <span style="width: {{ max($slice['share'], 2) }}%;"></span>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{-- totals --}}
            <div class="cbc-foot">
                <div><span>{{ $copy['tile'] }}</span><strong>{{ $total }}</strong></div>
                <div><span>Projects</span><strong>{{ $totalPrograms }}</strong></div>
                <div><span>Beneficiaries</span><strong>{{ $totalBeneficiaries }}</strong></div>
            </div>

            {{-- "Other" tooltip: the sectors inside it --}}
            @if ($otherIndex !== null)
                <div class="cbc-tip" :class="{ 'is-open': active === {{ $otherIndex }} }"
                    :style="{ left: tipX + 'px', top: tipY + 'px' }">
                    <div class="cbc-tip-title">Inside “Other”</div>

                    @foreach ($slices[$otherIndex]['items'] as $item)
                        <div class="cbc-tip-row">
                            <span class="n">{{ $item['name'] }}</span>
                            <span class="a">{{ $item['amount'] }}</span>
                            <span class="p">{{ $item['pct'] }}</span>
                        </div>
                    @endforeach

                    @if ($slices[$otherIndex]['more'] > 0)
                        <div class="cbc-tip-more">+ {{ $slices[$otherIndex]['more'] }} more</div>
                    @endif
                </div>
            @endif
        @endif
    </div>
</x-filament-widgets::widget>
