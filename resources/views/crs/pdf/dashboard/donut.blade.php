@php
    $circle = static fn (float $percent): array => [
        50 + 37 * sin(2 * M_PI * $percent / 100),
        50 - 37 * cos(2 * M_PI * $percent / 100),
    ];
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 100 100">';
    foreach ($slices as $slice) {
        $color = e($slice['color']);
        if ($slice['share'] >= 99.99) {
            $svg .= '<circle cx="50" cy="50" r="37" fill="none" stroke="' . $color . '" stroke-width="21"/>';
            continue;
        }

        [$x1, $y1] = $circle($slice['start']);
        [$x2, $y2] = $circle($slice['start'] + $slice['len']);
        $largeArc = $slice['len'] > 50 ? 1 : 0;
        $svg .= sprintf(
            '<path d="M %.4F %.4F A 37 37 0 %d 1 %.4F %.4F" fill="none" stroke="%s" stroke-width="21"/>',
            $x1, $y1, $largeArc, $x2, $y2, $color,
        );
    }
    $svg .= '</svg>';
@endphp
<img src="data:image/svg+xml;base64,{{ base64_encode($svg) }}" style="width: {{ $size }}pt; height: {{ $size }}pt" alt="">
