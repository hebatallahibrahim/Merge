{{-- The CRS programme this well belongs to (merge day 4). Read from the shared database. --}}
<x-filament::section icon="heroicon-o-rectangle-stack" compact>
    <x-slot name="heading">CRS programme</x-slot>

    @if ($url)
        <x-slot name="afterHeader">
            <x-filament::link :href="$url" icon="heroicon-m-arrow-top-right-on-square" icon-position="after" size="sm">
                Open in CRS
            </x-filament::link>
        </x-slot>
    @endif

    <dl style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px 18px;font-size:13px;margin:0">
        <div style="grid-column:1/-1">
            <dt style="opacity:.65;font-size:12px">Programme</dt>
            <dd style="margin:0;font-weight:600">{{ $title !== '' ? $title : '—' }}</dd>
        </div>
        <div>
            <dt style="opacity:.65;font-size:12px">Code</dt>
            <dd style="margin:0;font-family:ui-monospace,monospace">{{ $code ?? '—' }}</dd>
        </div>
        <div>
            <dt style="opacity:.65;font-size:12px">Award</dt>
            <dd style="margin:0">
                {{ $award === null ? '—' : '$'.number_format($award, 2) }}
                @if ($award !== null && $wells > 1)
                    <span style="opacity:.65">for {{ $wells }} wells</span>
                @endif
            </dd>
        </div>
        <div>
            <dt style="opacity:.65;font-size:12px">Status</dt>
            <dd style="margin:0">{{ $status ?? '—' }}</dd>
        </div>
    </dl>
</x-filament::section>
