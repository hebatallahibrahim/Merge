{{-- The menu bar across the top (App\Filament\Support\TopMenu). A group with one screen is a plain link; the others open a list. --}}
@php($groups = \App\Filament\Support\TopMenu::groups())

@if ($groups !== [])
    <nav class="wms-top-menu" aria-label="Main menu">
        @foreach ($groups as $group)
            @if (count($group['items']) === 1)
                <a
                    {{ \Filament\Support\generate_href_html($group['items'][0]['url']) }}
                    @class(['wms-top-menu-btn', 'wms-active' => $group['active']])
                    @if ($group['active']) aria-current="page" @endif
                >
                    <x-filament::icon :icon="$group['icon']" class="wms-top-menu-icon" />
                    <span>{{ $group['label'] }}</span>
                </a>
            @else
                <div
                    class="wms-top-menu-group"
                    x-data="{ open: false }"
                    x-on:click.outside="open = false"
                    x-on:keydown.escape.window="open = false"
                >
                    <button
                        type="button"
                        @class(['wms-top-menu-btn', 'wms-active' => $group['active']])
                        x-on:click="open = ! open"
                        x-bind:aria-expanded="open.toString()"
                        aria-haspopup="true"
                    >
                        <x-filament::icon :icon="$group['icon']" class="wms-top-menu-icon" />
                        <span>{{ $group['label'] }}</span>
                        <x-filament::icon icon="heroicon-m-chevron-down" class="wms-top-menu-chevron" />
                    </button>

                    <div class="wms-top-menu-list" x-cloak x-show="open" x-transition.origin.top>
                        @foreach ($group['items'] as $item)
                            <a
                                {{ \Filament\Support\generate_href_html($item['url']) }}
                                @class(['wms-top-menu-item', 'wms-active' => $item['active']])
                                x-on:click="open = false"
                            >
                                @if ($item['icon'])
                                    <x-filament::icon :icon="$item['icon']" class="wms-top-menu-icon" />
                                @endif
                                <span>{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        @endforeach
    </nav>
@endif
