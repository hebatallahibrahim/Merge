<x-filament-widgets::widget>
    <div class="flex flex-wrap items-center gap-x-8 gap-y-3 rounded-xl bg-primary-50 px-5 py-4 ring-1 ring-primary-200 dark:bg-primary-500/10 dark:ring-primary-500/20">
        <div class="flex items-center gap-2 font-semibold">
            <x-filament::icon icon="heroicon-o-information-circle" class="h-6 w-6 text-primary-600" />
            Donor Care Role
        </div>
        @foreach ([
            ['heroicon-o-chat-bubble-oval-left-ellipsis', 'Contact donors for clarifications'],
            ['heroicon-o-map-pin', 'Send project location updates'],
            ['heroicon-o-photo', 'Share completion updates and photos'],
        ] as [$icon, $text])
            <div class="flex items-center gap-2 text-sm">
                <x-filament::icon :icon="$icon" class="h-5 w-5 text-primary-600" />
                {{ $text }}
            </div>
        @endforeach
    </div>
</x-filament-widgets::widget>
