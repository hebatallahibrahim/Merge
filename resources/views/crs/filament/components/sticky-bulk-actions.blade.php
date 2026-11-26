@php
    $page = $group->getTable()?->getLivewire();
    $target = $page && method_exists($page, 'getStickyBulkActionsTarget') ? $page->getStickyBulkActionsTarget() : null;
@endphp

@if ($target)
    <template x-teleport="#{{ $target }}" data-sticky-bulk-actions>
        <div
            class="fi-sticky-bulk"
            role="group"
            aria-label="Selected records"
            x-data="{
                topbarObserver: null,
                init() {
                    const topbar = document.querySelector('.fi-topbar-ctn')
                    if (!topbar) return

                    const positionStrip = () => {
                        this.$el.style.setProperty('--selection-top', `${topbar.getBoundingClientRect().bottom}px`)
                    }

                    positionStrip()
                    this.topbarObserver = new ResizeObserver(positionStrip)
                    this.topbarObserver.observe(topbar)
                },
                destroy() {
                    this.topbarObserver?.disconnect()
                },
            }"
            x-cloak
            x-show="getSelectedRecordsCount() > 0"
            x-transition:enter="fi-sticky-bulk-enter"
            x-transition:enter-start="fi-sticky-bulk-hidden"
            x-transition:leave="fi-sticky-bulk-leave"
            x-transition:leave-end="fi-sticky-bulk-hidden"
        >
            <span class="fi-sticky-bulk-count" role="status" x-text="getSelectedRecordsCount().toLocaleString() + ' selected'"></span>
            {!! $group->toEmbeddedHtml() !!}
            <button
                type="button"
                class="fi-sticky-bulk-clear"
                aria-label="Clear selection"
                x-on:click="deselectAllRecords()"
            >
                <x-filament::icon icon="heroicon-m-x-mark" aria-hidden="true" />
            </button>
        </div>
    </template>
@else
    {!! $group->toEmbeddedHtml() !!}
@endif
