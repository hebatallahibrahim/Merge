<x-filament::loading-section
    :column-span="$columnSpan"
    :column-start="$columnStart"
    :height="$height"
    x-intersect.once="$wire.loadWidget()"
/>
