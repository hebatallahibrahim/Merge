@php($maxProjects = max(1, max(array_column($markers, 'programs'))))
<svg xmlns="http://www.w3.org/2000/svg" width="780" height="238" viewBox="0 0 780 238">
    <rect width="780" height="238" fill="#dceef4"/>
    <path d="{{ trim(file_get_contents(resource_path('data/crs/dashboard-world-land.txt'))) }}" fill="#f5f2eb" fill-rule="evenodd" stroke="#b9c8cd" stroke-width="0.45" transform="translate(0 -6) scale(1.083333 .68)"/>
    @foreach (array_reverse($markers) as $marker)
        <circle cx="{{ (13 / 6) * ($marker['lng'] + 180) }}" cy="{{ max(7, min(231, 1.36 * (90 - $marker['lat']) - 6)) }}"
            r="{{ 2 + 8 * sqrt($marker['programs'] / $maxProjects) }}" fill="#ffb81c" fill-opacity=".78" stroke="#91621a" stroke-width="1"/>
    @endforeach
</svg>
