<x-filament-widgets::widget>
    <x-filament::section heading="Action queues">
        <div class="wms-queues__summary wms-queues__summary--welcome">
            @foreach ($queues as $queue)
                <a href="{{ $queue['url'] }}" class="wms-queues__tile">
                    <span class="wms-queues__tile-name">{{ $queue['name'] }}</span>
                    <span class="wms-queues__tile-count" style="color: {{ $queue['count'] === 0 ? '#16a34a' : $queue['colour'] }}">{{ $queue['count'] }}</span>
                    <span class="wms-queues__tile-track"><span style="width: {{ $queue['width'] }}%; background: {{ $queue['colour'] }}"></span></span>
                </a>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
