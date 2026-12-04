@php
    $ringLength = 2 * M_PI * 30;
    $awaitingTotal = max(1, array_sum(array_column($awaiting['segments'], 'value')));
    $activeTotal = max(1, $active['count']);
@endphp

<x-filament-widgets::widget>
    <div class="wms-kpis">
        {{-- Awaiting country: how long the gifts have waited --}}
        <div class="wms-kpi">
            <div class="wms-kpi__head">
                <span class="wms-kpi__icon wms-kpi__icon--amber">
                    <x-filament::icon icon="heroicon-o-globe-europe-africa" />
                </span>
                <span class="wms-kpi__label">Awaiting Country</span>
            </div>
            <div class="wms-kpi__value">{{ number_format($awaiting['count']) }}</div>
            <p class="wms-kpi__desc">Gifts received, destination not yet decided</p>

            <div class="wms-kpi__chart">
                <div class="wms-kpi__bar" role="img" aria-label="Gifts awaiting a country, by time waited">
                    @if ($awaiting['count'] === 0)
                        <span class="wms-kpi__bar-empty"></span>
                    @else
                        @foreach ($awaiting['segments'] as $segment)
                            @if ($segment['value'] > 0)
                                <span style="width: {{ $segment['value'] / $awaitingTotal * 100 }}%; background: {{ $segment['colour'] }}" title="{{ $segment['label'] }}: {{ $segment['value'] }}"></span>
                            @endif
                        @endforeach
                    @endif
                </div>
                @if ($awaiting['count'] === 0)
                    <p class="wms-kpi__note wms-kpi__note--good">Every gift has a country.</p>
                @else
                    <ul class="wms-kpi__legend">
                        @foreach ($awaiting['segments'] as $segment)
                            <li><i style="background: {{ $segment['colour'] }}"></i>{{ $segment['label'] }} <b>{{ $segment['value'] }}</b></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        {{-- Funded: share of open wells past the threshold --}}
        <div class="wms-kpi">
            <div class="wms-kpi__head">
                <span class="wms-kpi__icon wms-kpi__icon--blue">
                    <x-filament::icon icon="heroicon-o-banknotes" />
                </span>
                <span class="wms-kpi__label">Funded 70% or more</span>
            </div>
            <div class="wms-kpi__split">
                <div>
                    <div class="wms-kpi__value">{{ number_format($funded['count']) }}</div>
                    <p class="wms-kpi__desc">Open wells past the funding threshold</p>
                    <p class="wms-kpi__note">{{ $funded['count'] }} of {{ $funded['of'] }} open wells with a country</p>
                </div>
                <svg class="wms-kpi__ring" viewBox="0 0 80 80" role="img" aria-label="{{ $funded['percent'] }}% of open wells funded">
                    <circle cx="40" cy="40" r="30" class="wms-kpi__ring-track" />
                    <circle cx="40" cy="40" r="30" class="wms-kpi__ring-fill"
                        stroke-dasharray="{{ $ringLength * $funded['percent'] / 100 }} {{ $ringLength }}"
                        transform="rotate(-90 40 40)" />
                    <text x="40" y="45" text-anchor="middle" class="wms-kpi__ring-text">{{ $funded['percent'] }}%</text>
                </svg>
            </div>
        </div>

        {{-- Active: where the wells are --}}
        <div class="wms-kpi">
            <div class="wms-kpi__head">
                <span class="wms-kpi__icon wms-kpi__icon--gold">
                    <x-filament::icon icon="heroicon-o-wrench-screwdriver" />
                </span>
                <span class="wms-kpi__label">Active Projects</span>
            </div>
            <div class="wms-kpi__value">{{ number_format($active['count']) }}</div>
            <p class="wms-kpi__desc">Not yet closed or cancelled</p>

            <div class="wms-kpi__chart">
                <div class="wms-kpi__bar" role="img" aria-label="Active projects by stage">
                    @if ($active['count'] === 0)
                        <span class="wms-kpi__bar-empty"></span>
                    @else
                        @foreach ($active['segments'] as $segment)
                            @if ($segment['value'] > 0)
                                <span style="width: {{ $segment['value'] / $activeTotal * 100 }}%; background: {{ $segment['colour'] }}" title="{{ $segment['label'] }}: {{ $segment['value'] }}"></span>
                            @endif
                        @endforeach
                    @endif
                </div>
                <ul class="wms-kpi__legend">
                    @foreach ($active['segments'] as $segment)
                        @if ($segment['value'] > 0)
                            <li><i style="background: {{ $segment['colour'] }}"></i>{{ $segment['label'] }} <b>{{ $segment['value'] }}</b></li>
                        @endif
                    @endforeach
                </ul>
            </div>
        </div>

        {{-- Completed: year by year --}}
        <div class="wms-kpi">
            <div class="wms-kpi__head">
                <span class="wms-kpi__icon wms-kpi__icon--green">
                    <x-filament::icon icon="heroicon-o-check-badge" />
                </span>
                <span class="wms-kpi__label">Completed</span>
            </div>
            <div class="wms-kpi__value">{{ number_format($completed['count']) }}</div>
            <p class="wms-kpi__desc">Closed after technical acceptance</p>

            <div class="wms-kpi__chart">
                <div class="wms-kpi__columns" role="img" aria-label="Wells completed in each of the last six years">
                    @foreach ($completed['bars'] as $bar)
                        <div class="wms-kpi__column" title="{{ $bar['label'] }}: {{ $bar['value'] }}">
                            <span class="wms-kpi__column-value">{{ $bar['value'] ?: '' }}</span>
                            <span class="wms-kpi__column-bar" style="height: {{ max($bar['value'] > 0 ? 6 : 2, $bar['value'] / $completed['max'] * 100) }}%"></span>
                            <span class="wms-kpi__column-label">{{ $bar['label'] }}</span>
                        </div>
                    @endforeach
                </div>
                <p class="wms-kpi__note">{{ $completed['thisYear'] }} completed this year</p>
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
