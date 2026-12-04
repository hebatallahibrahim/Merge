@php
    use App\Crs\Filament\Support\Navigation\ModuleRegistry;

    $modules = ModuleRegistry::visible();
    $routeName = ModuleRegistry::currentRouteName();
@endphp

@if (count($modules))
    <nav class="fi-module-menu" aria-label="Modules">
        @foreach ($modules as $module)
            @php
                $isActive = $module->isActive($routeName);
                $activeItem = $module->getActiveItem($routeName);
                $sections = collect($module->getVisibleItems())->groupBy(fn ($item) => $item->getSection());
            @endphp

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
                    this.closeTimer = setTimeout(() => { if (!this.pinned) closeMenu() }, 220)
                },
                destroy() { this.cancelOpen(); this.cancelClose() },
            }">
                <x-filament::dropdown
                    placement="bottom-start"
                    :teleport="true"
                    :shift="true"
                    :offset="8"
                    x-on:module-menu-hover.window="if ($event.detail !== $el) { pinned = false; cancelOpen(); cancelClose(); close() }"
                >
                    <x-slot name="trigger">
                        <button
                            type="button"
                            aria-label="{{ $module->getLabel() }}"
                            x-on:pointerenter="
                                if ($event.pointerType === 'mouse' && window.matchMedia('(hover: hover)').matches) {
                                    cancelClose()
                                    if ($el.getAttribute('aria-expanded') !== 'true') {
                                        pinned = false
                                        const trigger = $el
                                        scheduleOpen(() => {
                                            $dispatch('module-menu-hover', $root)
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
                                    pinned = !(pinned && $el.getAttribute('aria-expanded') === 'true')
                                    if (pinned) {
                                        $dispatch('module-menu-hover', $root)
                                        if ($el.getAttribute('aria-expanded') !== 'true') open($el)
                                    } else close($event)
                                }
                            "
                            x-on:keyup.enter="cancelOpen(); cancelClose(); pinned = $el.getAttribute('aria-expanded') !== 'true'"
                            x-on:keyup.space="cancelOpen(); cancelClose(); pinned = $el.getAttribute('aria-expanded') !== 'true'"
                            @class(['fi-module-trigger', 'fi-module-trigger-active' => $isActive])
                            @if ($isActive) aria-current="true" @endif
                        >
                            @if ($module->getIcon())
                                <x-filament::icon :icon="$module->getIcon()" class="fi-module-trigger-icon" />
                            @endif
                            <span class="fi-module-trigger-label">{{ $module->getLabel() }}</span>
                            <x-filament::icon icon="heroicon-m-chevron-down" class="fi-module-trigger-chevron" aria-hidden="true" />
                        </button>
                    </x-slot>

                    @foreach ($sections as $section => $items)
                        <x-filament::dropdown.list
                            class="fi-module-dropdown-list"
                            x-on:pointerenter="cancelClose()"
                            x-on:pointerleave="if ($event.pointerType === 'mouse') scheduleClose(() => close())"
                        >
                            @if (filled($section))
                                <div
                                    class="fi-module-section"
                                    x-data="{ expanded: @js($items->containsStrict($activeItem)) }"
                                    x-id="['module-section-items']"
                                >
                                    <button
                                        type="button"
                                        class="fi-module-section-label"
                                        x-bind:aria-controls="$id('module-section-items')"
                                        x-bind:aria-expanded="expanded"
                                        x-on:click="expanded = !expanded"
                                    >
                                        <span>{{ $section }}</span>
                                        <x-filament::icon icon="heroicon-m-chevron-down" class="fi-module-section-chevron" aria-hidden="true" />
                                    </button>
                                    <div
                                        class="fi-module-section-panel"
                                        x-bind:id="$id('module-section-items')"
                                        x-bind:inert="!expanded"
                                        x-show="expanded"
                                        x-collapse.duration.180ms
                                    >
                                        <div class="fi-module-section-items" x-bind:class="{ 'fi-module-section-items-hidden': !expanded }">
                            @endif

                            @foreach ($items as $item)
                                @php $itemActive = $activeItem === $item; @endphp

                                <x-filament::dropdown.list.item
                                    tag="a"
                                    :href="$item->getUrl()"
                                    :icon="$item->getIcon()"
                                    color="gray"
                                    :aria-current="$itemActive ? 'page' : null"
                                    wire:navigate
                                >
                                    <span class="fi-module-destination">
                                        <span>{{ $item->getLabel() }}</span>
                                        @if ($itemActive)
                                            <x-filament::icon icon="heroicon-m-check" class="fi-module-destination-check" aria-hidden="true" />
                                        @endif
                                    </span>
                                </x-filament::dropdown.list.item>
                            @endforeach

                            @if (filled($section))
                                        </div>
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
