{{-- A CRS programme's wells, read live from Water Wells (merge day 4). Read-only: Open goes to the well in its own module. --}}
@php
    $cell = 'padding:8px 10px;border-bottom:1px solid rgba(127,127,127,.18);text-align:start;vertical-align:middle';
    $head = $cell.';font-weight:600;font-size:12px;opacity:.7';
@endphp

<div style="display:grid;gap:12px">
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;font-size:13px">
        <x-filament::badge color="info">{{ \App\Platform\Wells\CrsProgrammeWells::countLabel($count ?? 0, $done ?? 0) }}</x-filament::badge>
        <span>Paid to implementer: <strong>${{ number_format($paid ?? 0, 2) }}</strong></span>
        <span style="opacity:.65">· from Water Wells payments</span>
    </div>

    <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse;font-size:13px">
            <thead>
                <tr>
                    <th style="{{ $head }}">Well</th>
                    <th style="{{ $head }}">Village</th>
                    <th style="{{ $head }}">Stage</th>
                    <th style="{{ $head }}">Funding</th>
                    <th style="{{ $head }}">Updated</th>
                    <th style="{{ $head }}"><span class="sr-only">Open</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($wells ?? [] as $well)
                    <tr>
                        <td style="{{ $cell }};font-family:ui-monospace,monospace;font-weight:600">{{ $well['code'] }}</td>
                        <td style="{{ $cell }}">{{ $well['village'] ?? '—' }}</td>
                        <td style="{{ $cell }}"><x-filament::badge :color="$well['stage_color']">{{ $well['stage'] }}</x-filament::badge></td>
                        <td style="{{ $cell }}">{{ $well['funding'] }}</td>
                        <td style="{{ $cell }}">{{ $well['updated'] ?? '—' }}</td>
                        <td style="{{ $cell }};text-align:end">
                            @if ($well['url'])
                                <x-filament::link :href="$well['url']" target="_blank" icon="heroicon-m-arrow-top-right-on-square" icon-position="after" size="sm">
                                    Open
                                </x-filament::link>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
