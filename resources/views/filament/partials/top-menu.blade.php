{{--
    The menu bar across the top (App\Filament\Support\TopMenu), behaving as
    the CRS module menu does: a group opens when the mouse rests on it and
    closes shortly after it leaves; a click pins it open. The list is
    teleported to the page body, so the side menu never cuts it off.
--}}
@php($groups = \App\Filament\Support\TopMenu::groups())

@if ($groups !== [])
    <nav class="wms-top-menu" aria-label="Main menu">
        @foreach ($groups as $group)
            @php($sections = collect($group['items'])->groupBy('section'))

            <div x-data="{
                pinned: false,
                openTimer: null,
                closeTimer: null,
                cancelOpen() { clearTimeout(this.openTimer) },
                cancelClose() { clearTimeout(this.closeTimer) },
                scheduleOpen(openMenu) {
                    this.cancelOpen()
                    this.openTimer = setTimeout(openMenu, 40)
                },
                scheduleClose(closeMenu) {
                    this.cancelOpen()
                    this.cancelClose()
                    this.closeTimer = setTimeout(() => { if (! this.pinned) closeMenu() }, 220)
                },
                destroy() { this.cancelOpen(); this.cancelClose() },
            }">
                <x-filament::dropdown
                    placement="bottom-start"
                    :teleport="true"
                    :shift="true"
                    :offset="10"
                    x-on:wms-top-menu-hover.window="if ($event.detail !== $el) { pinned = false; cancelOpen(); cancelClose(); close() }"
                >
                    <x-slot name="trigger">
                        <button
                            type="button"
                            aria-label="{{ $group['label'] }}"
                            x-on:pointerenter="
                                if ($event.pointerType === 'mouse' && window.matchMedia('(hover: hover)').matches) {
                                    cancelClose()
                                    if ($el.getAttribute('aria-expanded') !== 'true') {
                                        pinned = false
                                        const trigger = $el
                                        scheduleOpen(() => {
                                            $dispatch('wms-top-menu-hover', $root)
                                            open(trigger)
                                        })
                                    }
                                }
                            "
                            x-on:pointerleave="if ($event.pointerType === 'mouse') scheduleClose(() => close())"
                            x-on:mousedown.stop="
                                if ($event.button === 0) {
                                    cancelOpen()
                                    cancelClose()
                                    pinned = ! (pinned && $el.getAttribute('aria-expanded') === 'true')
                                    if (pinned) {
                                        $dispatch('wms-top-menu-hover', $root)
                                        if ($el.getAttribute('aria-expanded') !== 'true') open($el)
                                    } else close($event)
                                }
                            "
                            x-on:keyup.enter="cancelOpen(); cancelClose(); pinned = $el.getAttribute('aria-expanded') !== 'true'"
                            x-on:keyup.space="cancelOpen(); cancelClose(); pinned = $el.getAttribute('aria-expanded') !== 'true'"
                            @class(['wms-top-menu-btn', 'wms-active' => $group['active']])
                            @if ($group['active']) aria-current="true" @endif
                        >
                            <x-filament::icon :icon="$group['icon']" class="wms-top-menu-icon" />
                            <span>{{ $group['label'] }}</span>
                            <x-filament::icon icon="heroicon-m-chevron-down" class="wms-top-menu-chevron" aria-hidden="true" />
                        </button>
                    </x-slot>

                    @foreach ($sections as $section => $items)
                        <x-filament::dropdown.list
                            class="wms-top-menu-list"
                            x-on:pointerenter="cancelClose()"
                            x-on:pointerleave="if ($event.pointerType === 'mouse') scheduleClose(() => close())"
                        >
                            @if (filled($section))
                                <div
                                    class="wms-top-menu-section"
                                    x-data="{ expanded: @js($items->contains('active', true)) }"
                                    x-id="['wms-top-menu-section']"
                                >
                                    <button
                                        type="button"
                                        class="wms-top-menu-section-label"
                                        x-bind:aria-controls="$id('wms-top-menu-section')"
                                        x-bind:aria-expanded="expanded"
                                        x-on:click="expanded = ! expanded"
                                    >
                                        <span>{{ $section }}</span>
                                        <x-filament::icon icon="heroicon-m-chevron-down" class="wms-top-menu-section-chevron" aria-hidden="true" />
                                    </button>
                                    <div
                                        class="wms-top-menu-section-items"
                                        x-bind:id="$id('wms-top-menu-section')"
                                        x-bind:inert="! expanded"
                                        x-show="expanded"
                                        x-collapse.duration.180ms
                                    >
                            @endif

                            @foreach ($items as $item)
                                <x-filament::dropdown.list.item
                                    tag="a"
                                    :href="$item['url']"
                                    :icon="$item['icon']"
                                    color="gray"
                                    :aria-current="$item['active'] ? 'page' : null"
                                    @class(['wms-top-menu-item', 'wms-active' => $item['active']])
                                    wire:navigate
                                >
                                    <span class="wms-top-menu-destination">
                                        <span>{{ $item['label'] }}</span>
                                        @if ($item['active'])
                                            <x-filament::icon icon="heroicon-m-check" class="wms-top-menu-check" aria-hidden="true" />
                                        @endif
                                    </span>
                                </x-filament::dropdown.list.item>
                            @endforeach

                            @if (filled($section))
                                    </div>
                                </div>
                            @endif
                        </x-filament::dropdown.list>
                    @endforeach
                </x-filament::dropdown>
            </div>
        @endforeach
    </nav>
@endif
