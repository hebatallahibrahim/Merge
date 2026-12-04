<svg xmlns="http://www.w3.org/2000/svg" width="280" height="108" viewBox="0 0 280 108">
    @foreach ($chart['ticks'] as $tick)
        @php
            $y = 98 - 85 * $tick['pct'] / 100;
        @endphp
        <line x1="39" x2="278" y1="{{ $y }}" y2="{{ $y }}" stroke="#dce1e8" stroke-width="0.7"/>
        <text x="35" y="{{ $y + 3 }}" text-anchor="end" fill="#546176" font-family="DejaVu Sans" font-size="9">{{ $tick['label'] }}</text>
    @endforeach
    @php
        $columnWidth = 239 / count($chart['bars']);
    @endphp
    @foreach ($chart['bars'] as $bar)
        @php
            $x = 39 + $columnWidth * ($loop->index + 0.23);
            $height = 85 * $bar['total_pct'] / 100;
            $actualHeight = $height * $bar['actual_share'] / 100;
        @endphp
        @if ($actualHeight < $height)
            <rect x="{{ $x }}" y="{{ 98 - $height }}" width="{{ $columnWidth * 0.54 }}" height="{{ $height }}" fill="{{ $chart['color'] }}" fill-opacity="0.22"/>
        @endif
        <rect x="{{ $x }}" y="{{ 98 - $actualHeight }}" width="{{ $columnWidth * 0.54 }}" height="{{ $actualHeight }}" fill="{{ $chart['color'] }}"/>
    @endforeach
</svg>
