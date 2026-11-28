@props([
    'id',
    'title' => 'Window',
    'width' => 800,
    'height' => 600,
    'minimized' => false,
    'maximized' => false,
    'index' => 0,
    'total' => 1,
])

<div x-data="reportWindow({
    id: @js($id),
    title: @js($title),
    width: @js((int) $width),
    height: @js((int) $height),
    minimized: @js((bool) $minimized),
    maximized: @js((bool) $maximized),
    index: @js((int) $index),
    total: @js((int) $total),
})" x-show="visible" x-transition:enter="rw-enter" x-transition:enter-start="rw-out"
    x-transition:enter-end="rw-in" x-transition:leave="rw-t" x-transition:leave-start="rw-in"
    x-transition:leave-end="rw-out" :style="frameStyle"
    :class="{ 'is-active': active, 'is-fullscreen': fullscreen, 'is-mobile': mobile }" class="rw-frame" role="dialog"
    :aria-label="title" x-bind:inert="mobile && !active" @pointerdown="focus()" @resize.window.debounce.150ms="clamp()" x-cloak>

    {{-- Title bar --}}
    <div class="rw-head" @pointerdown="startDrag($event)" @dblclick="onHeaderDblClick($event)">
        <span class="rw-badge" aria-hidden="true">
            <x-filament::icon icon="heroicon-o-window" />
        </span>
        <h3 class="rw-title" x-text="title" :title="title">{{ $title }}</h3>
        <div class="rw-controls" data-rw-no-drag>
            <button type="button" class="rw-ctl" x-show="mobile && active && $store.wm.keyboardOpen"
                x-on:pointerdown.prevent x-on:click="document.activeElement?.blur()" aria-label="Hide keyboard">
                Done
            </button>
            <button type="button" class="rw-ctl" aria-label="Minimize" title="Minimize" @click="minimize()">
                <x-filament::icon icon="heroicon-m-minus" />
            </button>
            <button type="button" class="rw-ctl" x-show="!mobile"
                x-bind:aria-label="maximized ? 'Restore window size' : 'Maximize'" @click="toggleMax()">
                <x-filament::icon x-show="!maximized" icon="heroicon-m-arrows-pointing-out" />
                <x-filament::icon x-show="maximized" icon="heroicon-m-arrows-pointing-in" />
            </button>
            <button type="button" class="rw-ctl rw-ctl-close" aria-label="Close" title="Close" @click="closeWindow()">
                <x-filament::icon icon="heroicon-m-x-mark" />
            </button>
        </div>
    </div>

    {{-- Progress bar --}}
    <div class="rw-progress" wire:loading.delay></div>

    {{-- Body content slot --}}
    <div class="rw-body" x-ref="body">
        {{ $slot }}
    </div>

    {{-- Resize handles --}}
    <div x-show="!fullscreen" @pointerdown="startResize($event)" class="rw-handles">
        <div class="rw-h rw-h-n" data-dir="n"></div>
        <div class="rw-h rw-h-s" data-dir="s"></div>
        <div class="rw-h rw-h-e" data-dir="e"></div>
        <div class="rw-h rw-h-w" data-dir="w"></div>
        <div class="rw-h rw-h-ne" data-dir="ne"></div>
        <div class="rw-h rw-h-nw" data-dir="nw"></div>
        <div class="rw-h rw-h-se" data-dir="se"></div>
        <div class="rw-h rw-h-sw" data-dir="sw"></div>
    </div>
</div>
