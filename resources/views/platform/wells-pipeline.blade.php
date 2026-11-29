{{-- Inline styles: this view sits in the CRS panel, whose theme is built from the CRS sources only. --}}
<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-beaker" heading="Wells pipeline">
        <x-slot name="description">
            {{ number_format($open) }} wells open · {{ number_format($closed) }} done · {{ number_format($linked) }} linked to a programme
        </x-slot>

        @if ($listUrl)
            <x-slot name="afterHeader">
                <x-filament::link :href="$listUrl" icon="heroicon-m-arrow-top-right-on-square" size="sm">
                    Open Water Wells
                </x-filament::link>
            </x-slot>
        @endif

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(9rem,1fr));gap:.75rem;">
            @foreach ($stages as $stage)
                @php($tag = $stage['url'] ? 'a' : 'div')
                <{{ $tag }} @if ($stage['url']) href="{{ $stage['url'] }}" @endif
                    style="display:block;padding:.75rem;border:1px solid rgba(120,120,120,.2);border-radius:.6rem;text-decoration:none;color:inherit;">
                    <div style="font-size:.75rem;opacity:.7;">{{ $stage['label'] }}</div>
                    <div style="font-size:1.5rem;font-weight:700;line-height:1.3;">{{ number_format($stage['count']) }}</div>
                    <div style="height:.3rem;border-radius:1rem;background:rgba(120,120,120,.15);overflow:hidden;">
                        <div style="height:100%;width:{{ round($stage['count'] / $max * 100) }}%;background:#0ea5e9;"></div>
                    </div>
                </{{ $tag }}>
            @endforeach

            @php($tag = $closedUrl ? 'a' : 'div')
            <{{ $tag }} @if ($closedUrl) href="{{ $closedUrl }}" @endif
                style="display:block;padding:.75rem;border:1px solid rgba(34,197,94,.35);border-radius:.6rem;text-decoration:none;color:inherit;">
                <div style="font-size:.75rem;opacity:.7;">Closed (done)</div>
                <div style="font-size:1.5rem;font-weight:700;line-height:1.3;color:#16a34a;">{{ number_format($closed) }}</div>
            </{{ $tag }}>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
