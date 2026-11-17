{{--
    What one engineering stage asks for. The row shows a short summary;
    the full list opens on hover (or tap), so the tab stays easy to scan.
    The card is moved to <body> so the table's scrolling does not cut it off.
--}}
@php
    $done = collect($items)->filter(fn ($i) => $i['have'] >= $i['need'])->count();
    $required = collect($items)->where('required', true)->count();
@endphp
<span class="wms-stage-chip"
      x-data="{ open: false, top: 0, left: 0, place() { const r = this.$el.getBoundingClientRect(); this.top = r.bottom + 6; this.left = Math.max(8, Math.min(r.left, window.innerWidth - 470)); } }"
      x-on:mouseenter="place(); open = true"
      x-on:mouseleave="open = false"
      x-on:scroll.window="open = false"
      x-on:click.stop="place(); open = ! open"
      x-on:click.outside="open = false"
      title="{{ $required }} required">
    {{ count($items) === 1 ? '1 item' : count($items).' items' }} · {{ $done }}/{{ count($items) }} in

    <template x-teleport="body">
        <div x-show="open" x-cloak x-transition.opacity.duration.100ms
             class="wms-stage-card" x-bind:style="`top:${top}px;left:${left}px`">
            <div class="wms-stage-card__title">{{ $title }}</div>
            <ul class="wms-checklist">
                @foreach ($items as $item)
                    @php($itemDone = $item['have'] >= $item['need'])
                    <li class="{{ $itemDone ? 'is-done' : '' }}">
                        <span class="wms-checklist__mark">{{ $itemDone ? '✓' : '○' }}</span>
                        <span class="wms-checklist__name">{{ $item['name'] }}</span>
                        <span class="wms-checklist__chip">{{ $item['type'] }}</span>
                        <span class="wms-checklist__count">{{ min($item['have'], $item['need']) }}/{{ $item['need'] }}</span>
                        <span class="wms-checklist__req {{ $item['required'] ? 'is-required' : '' }}">{{ $item['required'] ? 'Required' : 'Optional' }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </template>
</span>

@once
    <style>
        [x-cloak] { display: none !important; }
        .wms-stage-chip { display: inline-flex; margin-top: .3rem; padding: .05rem .55rem; border-radius: 999px; background: rgb(243 244 246); color: rgb(75 85 99); font-size: .72rem; white-space: nowrap; cursor: help; }
        .dark .wms-stage-chip { background: rgb(55 65 81); color: rgb(209 213 219); }
        .wms-stage-card { position: fixed; z-index: 60; width: 460px; max-width: calc(100vw - 16px); padding: .75rem .9rem; border-radius: .6rem; background: white; box-shadow: 0 10px 30px rgb(0 0 0 / .15); border: 1px solid rgb(229 231 235); }
        .dark .wms-stage-card { background: rgb(31 41 55); border-color: rgb(55 65 81); }
        .wms-stage-card__title { font-weight: 600; font-size: .8rem; margin-bottom: .4rem; }
        .wms-checklist { margin: 0; padding: 0; list-style: none; display: grid; gap: .3rem; font-size: .75rem; line-height: 1.1rem; }
        .wms-checklist li { display: grid; grid-template-columns: 1rem minmax(8rem, 1fr) auto 2.6rem 4.2rem; align-items: center; gap: .5rem; color: rgb(75 85 99); }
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
