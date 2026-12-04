<section class="block">
    <div class="keep">
        <h2>Global Project Footprint</h2>
        @if ($map['mapUnavailable'])
            <p class="muted">Map data is temporarily unavailable.</p>
        @else
            <p class="small muted">
                {{ number_format($map['countryCount']) }} locations mapped · {{ number_format($map['programCount']) }} projects mapped
                @if ($map['unmappedProgramCount'])
                    · {{ number_format($map['unmappedProgramCount']) }} unmapped projects
                @endif
            </p>
            @if ($map['markers'])
                @php
                    $svg = view('crs.pdf.dashboard.map', ['markers' => $map['markers']])->render();
                @endphp
                <img class="map" src="data:image/svg+xml;base64,{{ base64_encode($svg) }}" alt="World map showing the distribution of projects">
                <p class="small muted">Bubble size indicates project count · Basemap by Natural Earth</p>
            @else
                <p class="block muted">No mapped projects for this selection.</p>
            @endif
        @endif
    </div>

    @if ($map['markers'])
        @php
            $countries = $map['markers'];
            $columnCount = match (true) {
                count($countries) > 30 => 3,
                count($countries) > 12 => 2,
                default => 1,
            };
            $columnSize = (int) ceil(count($countries) / $columnCount);
            $columnWidth = (101 - $columnCount) / $columnCount;
        @endphp
        <h3 class="map-list-title">Countries on the map</h3>
        <table class="rows map-list">
            <thead>
                <tr>
                    @for ($column = 0; $column < $columnCount; $column++)
                        @if ($column)<th class="gutter"></th>@endif
                        <th style="width: {{ 0.53 * $columnWidth }}%">Country</th>
                        <th class="right" style="width: {{ 0.18 * $columnWidth }}%">Projects</th>
                        <th class="right" style="width: {{ 0.29 * $columnWidth }}%">Beneficiaries</th>
                    @endfor
                </tr>
            </thead>
            <tbody>
                @for ($index = 0; $index < $columnSize; $index++)
                    <tr>
                        @for ($column = 0; $column < $columnCount; $column++)
                            @if ($column)<td class="gutter"></td>@endif
                            @include('crs.pdf.dashboard.country-cells', ['marker' => $countries[$index + $column * $columnSize] ?? null])
                        @endfor
                    </tr>
                @endfor
            </tbody>
        </table>
    @endif
</section>
