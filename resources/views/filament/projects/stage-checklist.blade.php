{{-- What one engineering stage asks for, shown under the stage on the Engineering tab. --}}
<ul class="wms-checklist">
    @foreach ($items as $item)
        @php($done = $item['have'] >= $item['need'])
        <li class="{{ $done ? 'is-done' : '' }}">
            <span class="wms-checklist__mark">{{ $done ? '✓' : '○' }}</span>
            <span class="wms-checklist__name">{{ $item['name'] }}</span>
            <span class="wms-checklist__chip">{{ $item['type'] }}</span>
            <span class="wms-checklist__count">{{ min($item['have'], $item['need']) }}/{{ $item['need'] }}</span>
            <span class="wms-checklist__req {{ $item['required'] ? 'is-required' : '' }}">{{ $item['required'] ? 'Required' : 'Optional' }}</span>
        </li>
    @endforeach
</ul>

@once
    <style>
        .wms-checklist { margin: .4rem 0 0; padding: 0; list-style: none; display: grid; gap: .25rem; font-size: .75rem; line-height: 1.1rem; min-width: 26rem; }
        .wms-checklist li { display: grid; grid-template-columns: 1rem minmax(10rem, 1fr) auto 2.6rem 4.2rem; align-items: center; gap: .5rem; color: rgb(75 85 99); white-space: normal; }
        .dark .wms-checklist li { color: rgb(209 213 219); }
        .wms-checklist__mark { width: .9rem; text-align: center; color: rgb(156 163 175); }
        .wms-checklist li.is-done .wms-checklist__mark { color: rgb(22 163 74); font-weight: 700; }
        .wms-checklist__chip { justify-self: start; padding: 0 .45rem; border-radius: 999px; background: rgb(239 246 255); color: rgb(29 78 216); font-weight: 600; }
        .dark .wms-checklist__chip { background: rgb(30 58 138 / .4); color: rgb(191 219 254); }
        .wms-checklist__count { font-variant-numeric: tabular-nums; font-weight: 600; }
        .wms-checklist__req { color: rgb(107 114 128); }
        .wms-checklist__req.is-required { color: rgb(185 28 28); }
        .dark .wms-checklist__req.is-required { color: rgb(252 165 165); }
    </style>
@endonce
