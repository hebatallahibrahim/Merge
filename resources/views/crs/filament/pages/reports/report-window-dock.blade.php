{{--
    Include this ONCE on the page that hosts the report windows (outside any @foreach of windows):
        @include('filament.pages.report-windows-dock')
    It provides: the bottom dock (taskbar), the shared window manager, the Alpine component and all CSS.
--}}
<style>
    /* ===================== Theme tokens ===================== */
    .rw-frame,
    .rw-dock {
        --rw-surface: #ffffff;
        --rw-head: linear-gradient(#fafafa, #f3f4f6);
        --rw-body: #f9fafb;
        --rw-border: #e5e7eb;
        --rw-text: #111827;
        --rw-muted: #6b7280;
        --rw-hover: rgba(17, 24, 39, .07);
        --rw-accent: #facc15;
        --rw-badge-bg: #fef3c7;
        --rw-badge-fg: #92400e;
        --rw-grip: rgba(107, 114, 128, .55);
        --rw-shadow: 0 10px 15px -3px rgba(0, 0, 0, .08), 0 4px 6px -4px rgba(0, 0, 0, .06), 0 0 0 1px rgba(0, 0, 0, .02);
        --rw-shadow-active: 0 25px 50px -12px rgba(0, 0, 0, .28), 0 8px 16px -8px rgba(0, 0, 0, .15);
        --rw-dock-bg: rgba(255, 255, 255, .97);
    }

    .dark .rw-frame,
    .dark .rw-dock {
        --rw-surface: #18181b;
        --rw-head: linear-gradient(#27272a, #202023);
        --rw-body: #0f0f11;
        --rw-border: rgba(255, 255, 255, .1);
        --rw-text: #f4f4f5;
        --rw-muted: #a1a1aa;
        --rw-hover: rgba(255, 255, 255, .09);
        --rw-badge-bg: rgba(250, 204, 21, .15);
        --rw-badge-fg: #fde047;
        --rw-grip: rgba(161, 161, 170, .6);
        --rw-shadow: 0 10px 15px -3px rgba(0, 0, 0, .5);
        --rw-shadow-active: 0 25px 50px -12px rgba(0, 0, 0, .75);
        --rw-dock-bg: rgba(24, 24, 27, .97);
    }

    /* ===================== Window frame ===================== */
    .rw-frame {
        position: fixed;
        z-index: 50;
        display: flex;
        flex-direction: column;
        min-width: 0;
        color: var(--rw-text);
        background: var(--rw-surface);
        border: 1px solid var(--rw-border);
        border-radius: 14px;
        box-shadow: var(--rw-shadow);
        overflow: hidden;
        transform-origin: 50% 100%;
        /* Position and size have no default transition so dragging and resizing stay responsive. */
        /* No transition on the shadow: animating a big blurred box-shadow repaints the whole window (table
           included) on every frame, which showed up as a hitch exactly when you pressed on a window. */
    }

    .rw-frame.is-active {
        box-shadow: var(--rw-shadow-active);
    }

    /* no easing while dragging / resizing, otherwise the window lags behind the pointer */
    .rw-frame.rw-busy {
        transition: none;
    }

    /* Set while the mouse hovers the title bar or an edge, i.e. just BEFORE a drag / resize can start.
       The browser builds the GPU layer then, instead of during the first frames of the gesture (which
       is what made the start of a drag stutter). It is removed again shortly after the mouse leaves,
       because a layer like this would also trap Filament's full-screen modals inside the window. */
    .rw-frame.rw-hot {
        will-change: transform;
    }

    .rw-frame.is-mobile {
        --rw-mobile-dock-space: calc(56px + env(safe-area-inset-bottom, 0px));
        --rw-fallback-height: 100vh;
        inset-inline: 0;
        top: var(--rw-visible-top, 0px);
        height: max(0px, calc(var(--rw-visible-height, var(--rw-fallback-height)) - var(--rw-mobile-dock-space)));
        border-radius: 0;
        border-width: 0;
    }

    @supports (height: 100dvh) {
        .rw-frame.is-mobile {
            --rw-fallback-height: 100dvh;
        }
    }

    .rw-keyboard-open .rw-frame.is-mobile {
        --rw-mobile-dock-space: 0px;
    }

    .rw-frame.is-mobile .rw-ctl {
        width: 44px;
        height: 44px;
    }

    /* open / minimize animation */
    .rw-t {
        transition: opacity .12s ease-out, scale .12s ease-out, translate .12s ease-out;
    }

    .rw-enter {
        transition: opacity .18s ease-out, translate .18s cubic-bezier(.2, .8, .2, 1);
    }

    .rw-in {
        opacity: 1;
        translate: 0 0;
    }

    .rw-out {
        opacity: 0;
        translate: 0 8px;
    }

    /* ===================== Title bar ===================== */
    .rw-head {
        display: flex;
        align-items: center;
        gap: .75rem;
        flex: none;
        height: 46px;
        padding: 0 .5rem 0 .875rem;
        background: var(--rw-head);
        border-bottom: 1px solid var(--rw-border);
        cursor: grab;
        user-select: none;
        touch-action: none;
    }

    .rw-frame.is-fullscreen .rw-head {
        cursor: default;
    }

    .rw-badge {
        display: grid;
        place-items: center;
        flex: none;
        width: 28px;
        height: 28px;
        border-radius: 8px;
        background: var(--rw-badge-bg);
        color: var(--rw-badge-fg);
    }

    .rw-badge svg {
        width: 16px;
        height: 16px;
    }

    .rw-title {
        flex: 1 1 auto;
        min-width: 0;
        margin: 0;
        font-size: .8125rem;
        font-weight: 600;
        line-height: 1.2;
        letter-spacing: .005em;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        transition: opacity .15s ease;
    }

    .rw-frame:not(.is-active) .rw-title {
        opacity: .65;
    }

    .rw-controls {
        display: flex;
        align-items: center;
        gap: 2px;
        flex: none;
    }

    .rw-ctl {
        display: grid;
        place-items: center;
        width: 34px;
        height: 30px;
        border: 0;
        border-radius: 8px;
        background: transparent;
        color: var(--rw-muted);
        cursor: pointer;
        transition: background-color .12s ease, color .12s ease;
    }

    .rw-ctl svg {
        width: 16px;
        height: 16px;
    }

    .rw-ctl:hover {
        background: var(--rw-hover);
        color: var(--rw-text);
    }

    .rw-ctl-close:hover {
        background: #ef4444;
        color: #fff;
    }

    .rw-ctl:focus-visible {
        outline: 2px solid var(--rw-accent);
        outline-offset: -2px;
    }

    /* ===================== Progress line ===================== */
    .rw-progress {
        position: absolute;
        left: 0;
        right: 0;
        top: 46px;
        height: 2px;
        z-index: 2;
        background: linear-gradient(90deg, transparent, var(--rw-accent), transparent) 0 0 / 40% 100% no-repeat;
        animation: rw-slide 1s linear infinite;
    }

    @keyframes rw-slide {
        from {
            background-position: -40% 0;
        }

        to {
            background-position: 140% 0;
        }
    }

    /* ===================== Content ===================== */
    .rw-body {
        flex: 1 1 auto;
        min-height: 0;
        padding: 1rem;
        /* Creates a clear buffer zone at the bottom */
        overflow-y: auto;
        overflow-x: hidden;
        overscroll-behavior: contain;
        background: var(--rw-body);
        position: relative;
    }

    .rw-body:has(.rw-native-hidden),
    .rw-body:has(table) {
        padding-bottom: 0 !important;
    }

    .rw-frame.is-mobile .rw-body {
        padding: .75rem;
    }

    /* ---- Sticky horizontal scrollbar (one per window, drives that window's table) ---- */
    .rw-native-hidden {
        scrollbar-width: none;
    }

    .rw-native-hidden::-webkit-scrollbar {
        display: none;
    }





    /* ===================== Resize handles ===================== */
    .rw-handles {
        display: contents;
    }

    .rw-h {
        position: absolute;
        z-index: 3;
        touch-action: none;
    }

    .rw-h-n {
        top: 0;
        left: 14px;
        right: 14px;
        height: 6px;
        cursor: ns-resize;
    }

    .rw-h-s {
        bottom: 0;
        left: 14px;
        right: 14px;
        height: 6px;
        cursor: ns-resize;
    }

    .rw-h-e {
        right: 0;
        top: 14px;
        bottom: 14px;
        width: 6px;
        cursor: ew-resize;
    }

    .rw-h-w {
        left: 0;
        top: 14px;
        bottom: 14px;
        width: 6px;
        cursor: ew-resize;
    }

    .rw-h-ne,
    .rw-h-nw,
    .rw-h-se,
    .rw-h-sw {
        width: 14px;
        height: 14px;
    }

    .rw-h-ne {
        top: 0;
        right: 0;
        cursor: nesw-resize;
    }

    .rw-h-sw {
        bottom: 0;
        left: 0;
        cursor: nesw-resize;
    }

    .rw-h-nw {
        top: 0;
        left: 0;
        cursor: nwse-resize;
    }

    .rw-h-se {
        bottom: 0;
        right: 0;
        cursor: nwse-resize;
        /* small grip, so people can see the window is resizable */
        background: linear-gradient(135deg, transparent 50%, var(--rw-grip) 50% 58%, transparent 58% 70%, var(--rw-grip) 70% 78%, transparent 78%);
        border-bottom-right-radius: 13px;
    }

    /* ===================== Dock (taskbar) ===================== */
    .rw-dock {
        position: fixed;
        left: 0;
        right: 0;
        bottom: 10px;
        z-index: 39;
        /* above windows, below Filament modals */
        display: flex;
        gap: 6px;
        width: max-content;
        max-width: calc(100vw - 24px);
        margin-inline: auto;
        padding: 6px;
        background: var(--rw-dock-bg);
        border: 1px solid var(--rw-border);
        border-radius: 16px;
        box-shadow: 0 10px 30px -8px rgba(0, 0, 0, .25);
        overflow-x: auto;
        scrollbar-width: none;
    }

    .rw-dock::-webkit-scrollbar {
        display: none;
    }

    .rw-dock-from {
        opacity: 0;
        translate: 0 16px;
    }

    .rw-dock-to {
        opacity: 1;
        translate: 0 0;
    }

    .rw-chip {
        position: relative;
        flex: none;
        border-radius: 11px;
        transition: background-color .15s ease, opacity .15s ease;
    }

    .rw-chip:hover {
        background: var(--rw-hover);
    }

    .rw-chip.is-active {
        background: var(--rw-hover);
    }

    .rw-chip-main {
        display: flex;
        align-items: center;
        gap: .5rem;
        max-width: 210px;
        height: 36px;
        padding: 0 1.9rem 0 .4rem;
        /* room for the close button */
        border: 0;
        border-radius: 11px;
        background: transparent;
        color: var(--rw-text);
        font-size: .8125rem;
        font-weight: 500;
        cursor: pointer;
    }

    .rw-chip-main:focus-visible {
        outline: 2px solid var(--rw-accent);
        outline-offset: -2px;
    }

    .rw-chip-icon {
        display: grid;
        place-items: center;
        flex: none;
        width: 24px;
        height: 24px;
        border-radius: 7px;
        background: var(--rw-badge-bg);
        color: var(--rw-badge-fg);
    }

    .rw-chip-icon svg {
        width: 14px;
        height: 14px;
    }

    .rw-chip-title {
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
    }

    /* minimized windows look dimmed; the active one gets an amber marker */
    .rw-chip.is-min .rw-chip-main {
        opacity: .6;
    }

    .rw-chip::after {
        content: "";
        position: absolute;
        left: 50%;
        bottom: 1px;
        width: 14px;
        height: 3px;
        margin-left: -7px;
        border-radius: 3px;
        background: var(--rw-accent);
        opacity: 0;
        scale: .4 1;
        transition: opacity .15s ease, scale .2s ease;
    }

    .rw-chip.is-active::after {
        opacity: 1;
        scale: 1 1;
    }

    .rw-chip-close {
        position: absolute;
        top: 50%;
        right: 5px;
        display: grid;
        place-items: center;
        width: 22px;
        height: 22px;
        margin-top: -11px;
        border: 0;
        border-radius: 6px;
        background: transparent;
        color: var(--rw-muted);
        cursor: pointer;
        opacity: 0;
        transition: opacity .12s ease, background-color .12s ease, color .12s ease;
    }

    .rw-chip:hover .rw-chip-close,
    .rw-chip-close:focus-visible {
        opacity: 1;
    }

    .rw-chip-close:hover {
        background: #ef4444;
        color: #fff;
    }

    .rw-chip-close svg {
        width: 12px;
        height: 12px;
    }

    /* touch screens have no hover: keep the close button visible */
    @media (hover: none) {
        .rw-chip-close {
            opacity: .8;
        }
    }

    @media (max-width: 767px), (pointer: coarse) and (max-height: 500px) {
        .rw-dock {
            bottom: calc(6px + env(safe-area-inset-bottom, 0px) + var(--rw-visible-bottom, 0px));
        }

        .rw-keyboard-open .rw-dock {
            visibility: hidden;
        }

        .rw-chip-main {
            max-width: 150px;
        }
    }

    @media (prefers-reduced-motion: reduce) {

        .rw-frame,
        .rw-t,
        .rw-enter,
        .rw-chip,
        .rw-chip::after {
            transition: none;
        }

        .rw-progress {
            animation: none;
        }
    }

    .rw-dock-tools {
        display: flex;
        align-items: center;
        gap: 2px;
        flex: none;
        padding-right: 6px;
        margin-right: 2px;
        border-right: 1px solid var(--rw-border);
    }

    .rw-dock-btn {
        display: grid;
        place-items: center;
        width: 34px;
        height: 36px;
        border: 0;
        border-radius: 10px;
        background: transparent;
        color: var(--rw-muted);
        cursor: pointer;
        transition: background-color .12s ease, color .12s ease, opacity .12s ease;
    }

    .rw-dock-btn svg {
        width: 18px;
        height: 18px;
    }

    .rw-dock-btn:hover:not(:disabled) {
        background: var(--rw-hover);
        color: var(--rw-text);
    }

    .rw-dock-btn:disabled {
        opacity: .35;
        cursor: default;
    }

    .rw-dock-btn:focus-visible {
        outline: 2px solid var(--rw-accent);
        outline-offset: -2px;
    }

    .rw-dock-btn-danger:hover:not(:disabled) {
        background: #ef4444;
        color: #fff;
    }
</style>

{{-- ===================== Dock markup ===================== --}}
<div x-data x-show="$store.wm && $store.wm.list.length" x-cloak x-transition:enter="rw-t"
    x-transition:enter-start="rw-dock-from" x-transition:enter-end="rw-dock-to" x-transition:leave="rw-t"
    x-transition:leave-start="rw-dock-to" x-transition:leave-end="rw-dock-from" class="rw-dock" role="toolbar"
    aria-label="Open report windows">

    <div class="rw-dock-tools" x-show="$store.wm.list.length > 1">
        <!-- Minimize All -->
        <button type="button" class="rw-dock-btn" x-tooltip="'Minimize all'"
            :disabled="$store.wm.list.every(w => w.minimized)" @click="$store.wm.minimizeAll()">
            <x-filament::icon icon="heroicon-m-chevron-double-down" />
        </button>

        <!-- Restore All -->
        <button type="button" class="rw-dock-btn" x-tooltip="'Restore all'"
            :disabled="!$store.wm.list.some(w => w.minimized)" @click="$store.wm.restoreAll()">
            <x-filament::icon icon="heroicon-m-chevron-double-up" />
        </button>

        <!-- Tile Windows -->
        <button type="button" class="rw-dock-btn" x-tooltip="'Tile Windows'"
            :disabled="$store.wm.list.every(w => w.minimized)" @click="$store.wm.tile()">
            <x-filament::icon icon="heroicon-o-squares-2x2" />
        </button>

        <button type="button" class="rw-dock-btn rw-dock-btn-danger" x-tooltip="'Close all'"
            @click="$store.wm.closeAll()">
            <x-filament::icon icon="heroicon-o-x-circle" />
        </button>
    </div>
    <template x-for="w in ($store.wm ? $store.wm.list : [])" :key="w.id">
        <div class="rw-chip" :class="{ 'is-active': $store.wm.active === w.id && !w.minimized, 'is-min': w.minimized }">
            <button type="button" class="rw-chip-main" @click="$store.wm.toggle(w.id)"
                :title="w.minimized ? 'Restore: ' + w.title : w.title"
                :aria-pressed="$store.wm.active === w.id && !w.minimized">
                <span class="rw-chip-icon" aria-hidden="true">
                    <x-filament::icon icon="heroicon-o-table-cells" />
                </span>
                <span class="rw-chip-title" x-text="w.title"></span>
            </button>

            <button type="button" class="rw-chip-close" title="Close" aria-label="Close window"
                @click.stop="w.close && w.close()">
                <x-filament::icon icon="heroicon-m-x-mark" />
            </button>
        </div>
    </template>
</div>

{{-- ===================== Window manager + Alpine component ===================== --}}
<script>
    (function() {
        if (window.__rwBoot) return;
        window.__rwBoot = true;

        const GAP = 12; // space around a maximized window
        const DOCK = 64; // room reserved for the dock at the bottom
        const HEAD = 46; // title bar height
        const MIN_W = 380;
        const MIN_H = 260;
        const Z_BASE = 65; // above Filament's sidebar / topbar ...
        const Z_MAX = 75; // ... but below its modals (z-40) and the dock (z-39)
        const clamp = (v, lo, hi) => Math.min(Math.max(v, lo), Math.max(lo, hi));
        const root = document.documentElement;
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const mobileLayout = window.matchMedia('(max-width: 767px), (pointer: coarse) and (max-height: 500px)');

        window.pdDiscussionScroller = (element) =>
            (element.closest('.rw-frame.is-mobile') && element.closest('[data-discussion-feed]')) ||
            element.closest('.rw-body');

        // // Marks the page so the app-wide .sticky-hscroll can be hidden by plain CSS (see top of the file)
        // const syncPage = () => root.classList.toggle('rw-page', !!document.querySelector('.rw-dock'));
        // document.addEventListener('livewire:navigated', syncPage);
        // syncPage();

        // Shared timing for the window's short animations.
        const animate = (el, frames, ms) => {
            if (reducedMotion.matches || !el.animate) return;
            return el.animate(frames, {
                duration: ms,
                easing: 'cubic-bezier(.2,.8,.2,1)'
            });
        };

        window.pdFocusComment = function(marker, commentId) {
            const deadline = performance.now() + 300;

            const reveal = (now) => {
                if (!marker.isConnected) return;

                const comment = marker.closest('.pd-panel')?.querySelector('#comment-' + commentId);
                if (!comment) return;

                // A reply can be present in the DOM before its thread has expanded.
                if (!comment.getClientRects().length) {
                    if (now < deadline) requestAnimationFrame(reveal);
                    return;
                }

                const body = window.pdDiscussionScroller(comment);
                if (body) {
                    const target = comment.getBoundingClientRect();
                    const viewport = body.getBoundingClientRect();
                    body.scrollTo({
                        top: body.scrollTop + target.top - viewport.top - Math.max(0, (body.clientHeight - target.height) / 2),
                        behavior: reducedMotion.matches ? 'instant' : 'smooth',
                    });
                }

                comment.classList.add('pd-comment--highlight');
                setTimeout(() => comment.classList.remove('pd-comment--highlight'), 1500);
            };

            requestAnimationFrame(reveal);
        };

        // Let windows take focus while Filament's notification panel (a focus trap) is open.
        // Registered at page load, so it runs BEFORE the trap's own capture listener.
        ['focusin', 'focusout'].forEach((type) => {
            document.addEventListener(type, (e) => {
                const t = e.target;
                if (t && t.closest && t.closest('.rw-frame')) {
                    e.stopImmediatePropagation();
                }
            }, true);
        });

        const closeNotifications = () =>
            window.dispatchEvent(new CustomEvent('close-modal', {
                detail: {
                    id: 'database-notifications'
                }
            }));

        document.addEventListener('livewire:navigated', closeNotifications);
        document.addEventListener('livewire:initialized', closeNotifications);

        function register() {
            if (window.__rwRegistered) return;
            window.__rwRegistered = true;

            // ---------- Shared window manager (also drives the dock) ----------
            Alpine.store('wm', {
                list: [],
                active: null,
                layoutVersion: 0,
                keyboardOpen: false,

                find(id) {
                    return this.list.find(w => w.id === id);
                },
                top() {
                    let best = null;
                    for (const w of this.list) {
                        if (!w.minimized && (!best || w.z > best.z)) best = w;
                    }
                    return best;
                },

                // renumber z-indexes 0..n in current order (cheap: at most 4 windows)
                rank() {
                    [...this.list].sort((a, b) => a.z - b.z).forEach((w, i) => {
                        const z = Math.min(Z_BASE + i, Z_MAX);
                        if (w.z !== z) w.z = z;
                    });
                },

                add(win) {
                    let moves = [];
                    if (!this.find(win.id)) {
                        if (!win.minimized) moves = this.captureLayoutMoves({ animateResize: true });
                        this.list.push({
                            minimized: false,
                            z: Z_BASE,
                            close: null,
                            ...win
                        });
                        this.layoutVersion++;
                    }
                    if (!win.minimized) this.bring(win.id);
                    this.list = [...this.list];
                    this.playLayoutMoves(moves);
                },

                remove(id, { animateLayout = false } = {}) {
                    const removed = this.find(id);
                    if (!removed) return;
                    const moves = animateLayout && !removed.minimized
                        ? this.captureLayoutMoves({ excludedId: id })
                        : [];

                    this.list = this.list.filter(w => w.id !== id);
                    this.layoutVersion++;
                    this.rank();
                    if (this.active === id) this.active = this.top() ? this.top().id : null;
                    this.playLayoutMoves(moves);
                },

                captureLayoutMoves({ excludedId, animateResize = false } = {}) {
                    if (reducedMotion.matches) return [];
                    return this.list.filter(w => w.id !== excludedId && !w.minimized)
                        .map(w => w.prepareLayoutMove(animateResize)).filter(Boolean);
                },

                playLayoutMoves(moves) {
                    if (!moves.length) return;
                    const version = this.layoutVersion;
                    const list = this.list;
                    // Alpine applies the new bounds in its queued update, before the next paint.
                    queueMicrotask(() => {
                        if (version !== this.layoutVersion || list !== this.list) return;
                        const animations = moves.map(measure => measure()).filter(Boolean);
                        animations.forEach(play => play());
                    });
                },

                bring(id) {
                    const w = this.find(id);
                    if (!w) return;
                    w.minimized = false;
                    w.z = 9999; // goes to the end of the ranking, then everything is renumbered
                    this.rank();
                    this.active = id;
                },

                minimize(id) {
                    const w = this.find(id);
                    if (!w || w.minimized) return;
                    const moves = this.captureLayoutMoves({ excludedId: id, animateResize: true });
                    w.freezeBeforeMinimize();
                    w.minimized = true;
                    this.list = [...this.list];
                    if (this.active === id) this.active = this.top() ? this.top().id : null;
                    this.playLayoutMoves(moves);
                },

                // dock click: restore -> focus -> minimize
                toggle(id) {
                    const w = this.find(id);
                    if (!w) return;
                    if (w.minimized || this.active !== id) this.bring(id);
                    else this.minimize(id);
                },

                minimizeAll() {
                    this.list.filter(w => !w.minimized).forEach(w => w.freezeBeforeMinimize());
                    this.list = this.list.map(w => w.minimized ? w : { ...w, minimized: true });
                    this.active = null;
                },

                closeAll() {
                    const wins = [...this.list];
                    if (!wins.length) return;
                    // Let every window capture its current bounds from the same layout.
                    wins.forEach(w => {
                        if (w.close) w.close({
                            quiet: true
                        });
                    });
                    this.list = [];
                    this.active = null;
                    this.layoutVersion++;
                    try {
                        Livewire.dispatch('close-all-windows');
                    } catch (_) {}
                },

                restoreAll() {
                    if (!this.list.some(w => w.minimized)) return;
                    const moves = this.captureLayoutMoves();
                    this.list = this.list.map(w => w.minimized ? { ...w, minimized: false } : w);
                    this.tile();
                    const t = this.top();
                    this.active = t ? t.id : null;
                    this.playLayoutMoves(moves);
                },

                // re-apply the automatic layout (drops manual positions, un-maximizes)
                tile() {
                    this.layoutVersion++;
                    window.dispatchEvent(new CustomEvent('rw-tile'));
                },
            });

            const viewport = window.visualViewport;
            const wm = Alpine.store('wm');
            let heightBeforeKeyboard = 0;
            let layoutWidth = 0;
            let previousHeight = 0;
            let previousField = null;
            let viewportFrame = 0;

            const updateVisibleViewport = () => {
                viewportFrame = 0;
                const mobile = mobileLayout.matches && (!viewport || Math.abs(viewport.scale - 1) < .01);
                if (!mobile) {
                    wm.keyboardOpen = false;
                    root.classList.remove('rw-keyboard-open', 'rw-compact-keyboard');
                    for (const property of ['--rw-visible-height', '--rw-visible-top', '--rw-visible-bottom']) {
                        root.style.removeProperty(property);
                    }
                    heightBeforeKeyboard = layoutWidth = previousHeight = 0;
                    previousField = null;
                    return;
                }

                const height = Math.round(viewport?.height ?? window.innerHeight);
                const top = Math.round(viewport?.offsetTop ?? 0);
                const active = document.activeElement;
                const field = active?.closest('.rw-frame') &&
                    (active.matches('textarea, [contenteditable="true"]') ||
                        ['text', 'search', 'number', 'email', 'tel', 'url', 'password'].includes(active.type))
                    ? active : null;

                if (layoutWidth !== window.innerWidth) heightBeforeKeyboard = 0;
                layoutWidth = window.innerWidth;
                heightBeforeKeyboard = Math.max(heightBeforeKeyboard, height, window.innerHeight);
                const keyboardOpen = !!field && heightBeforeKeyboard - height > 96;
                wm.keyboardOpen = keyboardOpen;
                root.classList.toggle('rw-keyboard-open', keyboardOpen);
                root.classList.toggle('rw-compact-keyboard', keyboardOpen && height < 280);
                root.style.setProperty('--rw-visible-height', height + 'px');
                root.style.setProperty('--rw-visible-top', top + 'px');
                root.style.setProperty('--rw-visible-bottom', Math.max(0, window.innerHeight - top - height) + 'px');

                if (field && (previousHeight !== height || previousField !== field)) {
                    const feed = field.closest('[data-discussion-feed]');
                    if (feed) {
                        const bounds = feed.getBoundingClientRect();
                        const fieldBounds = field.getBoundingClientRect();
                        // Keep an inline reply or edit in view as the keyboard opens.
                        const topGap = fieldBounds.top - bounds.top - 8;
                        const bottomGap = fieldBounds.bottom - bounds.bottom + 8;
                        if (topGap < 0) feed.scrollTop += topGap;
                        else if (bottomGap > 0) feed.scrollTop += Math.min(topGap, bottomGap);
                    }
                }
                previousHeight = height;
                previousField = field;
            };

            const scheduleViewportUpdate = () => {
                if (!viewportFrame) viewportFrame = requestAnimationFrame(updateVisibleViewport);
            };
            viewport?.addEventListener('resize', scheduleViewportUpdate);
            viewport?.addEventListener('scroll', scheduleViewportUpdate);
            window.addEventListener('resize', scheduleViewportUpdate);
            window.addEventListener('focusin', scheduleViewportUpdate, true);
            window.addEventListener('focusout', scheduleViewportUpdate, true);
            updateVisibleViewport();

            // ---------- One report window ----------
            Alpine.data('reportWindow', (cfg) => {
                // Geometry and the current gesture live OUTSIDE Alpine's reactive data. Moving a window
                // updates them 60+ times a second; going through reactive proxies and effects for every
                // pointer event is what made dragging feel heavy. The values are committed to the DOM
                // directly while dragging, and to reactive state once, when the gesture ends.
                const geo = {
                    x: 0,
                    y: 0,
                    w: 0,
                    h: 0
                };
                // The window's root element. Do NOT use this.$el inside methods: when a method is called from
                // an event handler, Alpine's $el is the element the handler is on (the title bar, the resize
                // handle wrapper, a button), not the window. That made only the title bar move while dragging
                // and the window itself jump when the mouse was released.
                let rootEl = null;
                let closingFrameStyle = null;
                let minimizedFrameStyle = null;
                let layoutAnimation = null;
                let hot = false; // GPU layer prepared (see .rw-hot)
                let coolTimer = 0;
                let op = null; // current drag / resize gesture
                let raf = 0; // pending animation frame
                let last = {
                    x: 0,
                    y: 0
                }; // latest pointer position

                const cool = () => {
                    if (op || !hot || !rootEl) return;
                    hot = false;
                    rootEl.classList.remove('rw-hot');
                };

                // one animation frame of a gesture: write straight to the element
                const step = () => {
                    raf = 0;
                    if (!op) return;

                    const dx = last.x - op.sx,
                        dy = last.y - op.sy;
                    const vw = window.innerWidth,
                        vh = window.innerHeight;

                    if (op.type === 'drag') {
                        // keep part of the title bar reachable
                        const nx = clamp(op.x + dx, 120 - op.w, vw - 120);
                        const ny = clamp(op.y + dy, 0, vh - DOCK - HEAD);
                        op.dx = nx - op.x;
                        op.dy = ny - op.y;
                        // transform only: moves the window on the GPU, no layout, no repaint of the table
                        op.el.style.transform = `translate3d(${op.dx}px, ${op.dy}px, 0)`;
                        return;
                    }

                    const d = op.dir;
                    const maxW = vw - GAP,
                        maxH = vh - DOCK;
                    let w = op.w,
                        h = op.h,
                        x = op.x,
                        y = op.y;

                    if (d.includes('e')) w = op.w + dx;
                    if (d.includes('w')) w = op.w - dx;
                    if (d.includes('s')) h = op.h + dy;
                    if (d.includes('n')) h = op.h - dy;

                    w = clamp(w, MIN_W, maxW);
                    h = clamp(h, MIN_H, maxH);

                    if (d.includes('w')) x = op.x + (op.w - w); // pin the right edge
                    if (d.includes('n')) y = op.y + (op.h - h); // pin the bottom edge
                    if (y < 0) {
                        if (d.includes('n')) h = Math.max(MIN_H, h + y);
                        y = 0;
                    }

                    op.nx = x;
                    op.ny = y;
                    op.nw = w;
                    op.nh = h;

                    const s = op.el.style;
                    s.left = x + 'px';
                    s.top = y + 'px';
                    s.width = w + 'px';
                    s.height = h + 'px';
                };

                const onMove = (e) => {
                    if (!op) return;
                    last.x = e.clientX;
                    last.y = e.clientY;
                    if (!raf) raf = requestAnimationFrame(step); // at most one write per frame
                };

                const onEnd = () => {
                    if (!op) return;
                    if (raf) {
                        cancelAnimationFrame(raf);
                        raf = 0;
                    }
                    step(); // apply the final pointer position

                    const o = op;
                    op = null;

                    o.target.removeEventListener('pointermove', onMove);
                    o.target.removeEventListener('pointerup', onEnd);
                    o.target.removeEventListener('pointercancel', onEnd);
                    o.target.removeEventListener('lostpointercapture', onEnd);
                    try {
                        o.target.releasePointerCapture(o.pid);
                    } catch (_) {}

                    if (o.type === 'drag') {
                        geo.x = o.x + (o.dx || 0);
                        geo.y = o.y + (o.dy || 0);
                        o.el.style.transform = '';
                        o.el.style.left = geo.x + 'px';
                        o.el.style.top = geo.y + 'px';
                    } else if (o.nw !== undefined) {
                        geo.x = o.nx;
                        geo.y = o.ny;
                        geo.w = o.nw;
                        geo.h = o.nh;
                    }

                    o.el.classList.remove('rw-busy');
                    root.classList.remove('rw-dragging');
                    o.cmp.rev++; // one reactive update, so Alpine's bindings agree with the DOM again
                };

                const begin = (cmp, e, target, type, dir) => {
                    layoutAnimation?.cancel();
                    op = {
                        type,
                        dir,
                        cmp,
                        target,
                        el: rootEl,
                        pid: e.pointerId,
                        sx: e.clientX,
                        sy: e.clientY,
                        x: geo.x,
                        y: geo.y,
                        w: geo.w,
                        h: geo.h,
                        dx: 0,
                        dy: 0,
                    };
                    last.x = e.clientX;
                    last.y = e.clientY;

                    target.setPointerCapture(e.pointerId);
                    // listeners exist only while a gesture is running, so an idle window costs nothing
                    target.addEventListener('pointermove', onMove, {
                        passive: true
                    });
                    target.addEventListener('pointerup', onEnd);
                    target.addEventListener('pointercancel', onEnd);
                    target.addEventListener('lostpointercapture', onEnd);

                    op.el.classList.add('rw-busy');
                    root.classList.add('rw-dragging'); // other scripts pause their measuring meanwhile
                };

                return {
                    id: cfg.id,
                    title: cfg.title,
                    maximized: !!cfg.maximized,
                    mobile: false,
                    dvh: true,
                    closed: false,
                    rev: 0,
                    custom: false, // user has dragged/resized this window
                    customVer: -1, // layout version the manual position belongs to

                    init() {
                        rootEl = this.$root || this.$el;
                        const wm = Alpine.store('wm');

                        // Prepare the GPU layer while the mouse is over the title bar / an edge.
                        // Native listeners (not Alpine attributes): pointerover fires constantly over the table.
                        this._over = (e) => {
                            if (op || this.fullscreen) return;
                            const zone = e.target.closest && e.target.closest('.rw-head, .rw-h');
                            clearTimeout(coolTimer);
                            if (zone) {
                                if (!hot) {
                                    hot = true;
                                    rootEl.classList.add('rw-hot');
                                }
                            } else if (hot) {
                                coolTimer = setTimeout(cool, 120);
                            }
                        };
                        this._leave = () => {
                            if (hot) {
                                clearTimeout(coolTimer);
                                coolTimer = setTimeout(cool, 200);
                            }
                        };
                        rootEl.addEventListener('pointerover', this._over, {
                            passive: true
                        });
                        rootEl.addEventListener('pointerleave', this._leave, {
                            passive: true
                        });

                        this.dvh = !!(window.CSS && CSS.supports && CSS.supports('height', '100dvh'));
                        this._mq = mobileLayout;
                        this._mqh = (e) => {
                            this.mobile = e.matches;
                        };
                        this.mobile = this._mq.matches;
                        this._mq.addEventListener('change', this._mqh);
                        this._tile = () => {
                            this.maximized = false;
                        };
                        window.addEventListener('rw-tile', this._tile);

                        // first geometry: cascade new windows so they never sit exactly on top of each other
                        // const vw = window.innerWidth,
                        //     vh = window.innerHeight;
                        // const cascade = (wm.list.length % 8) * 28;
                        // geo.w = clamp(cfg.width, MIN_W, vw - GAP * 2);
                        // geo.h = clamp(cfg.height, MIN_H, vh - DOCK - GAP);
                        // geo.x = clamp(Math.round((vw - geo.w) / 2) - 90 + cascade, GAP, vw - geo.w - GAP);
                        // geo.y = clamp(70 + cascade, GAP, vh - DOCK - geo.h);

                        // Safe fallback bounds before reactive tiling takes over
                        const vw = window.innerWidth,
                            vh = window.innerHeight;
                        geo.w = clamp(cfg.width, MIN_W, 800);
                        geo.h = clamp(cfg.height, MIN_H, 600);
                        geo.x = GAP;
                        geo.y = GAP;

                        wm.add({
                            id: this.id,
                            title: this.title,
                            minimized: !!cfg.minimized,
                            close: (opts) => this.closeWindow(opts),
                            freezeBeforeMinimize: () => this.freezeBeforeMinimize(),
                            prepareLayoutMove: (animateResize) => this.prepareLayoutMove(animateResize),
                        });
                        // geometry setup using explicit total count passed from backend
                        // const vw = window.innerWidth,
                        //     vh = window.innerHeight;

                        // const totalWindows = cfg.total || 1;
                        // const index = cfg.index !== undefined ? cfg.index : 0;

                        // if (totalWindows === 1) {
                        //     // Single window: standard centered comfortable width
                        //     geo.w = clamp(cfg.width, MIN_W, 900);
                        //     geo.h = clamp(cfg.height, MIN_H, vh - DOCK - 100);
                        //     geo.x = Math.round((vw - geo.w) / 2);
                        //     geo.y = GAP + 20;
                        // } else if (totalWindows === 2) {
                        //     // Exactly 2 windows: 2 wide columns in 1 row side-by-side
                        //     const cols = 2;
                        //     const availableW = vw - (GAP * (cols + 1));
                        //     geo.w = Math.max(MIN_W, Math.floor(availableW / cols));
                        //     geo.h = vh - DOCK - (GAP * 2);

                        //     geo.x = GAP + (index * (geo.w + GAP));
                        //     geo.y = GAP;
                        // } else if (totalWindows === 3) {
                        //     // 3 windows: 2 side-by-side on row 1, 1 full-width window on row 2
                        //     const availableW = vw - (GAP * 3);
                        //     const availableH = vh - DOCK - (GAP * 3);

                        //     const halfW = Math.max(MIN_W, Math.floor(availableW / 2));
                        //     const fullW = vw - (GAP * 2);
                        //     const halfH = Math.max(MIN_H, Math.floor(availableH / 2));

                        //     geo.h = halfH;

                        //     if (index === 0) {
                        //         // Top-Left window
                        //         geo.w = halfW;
                        //         geo.x = GAP;
                        //         geo.y = GAP;
                        //     } else if (index === 1) {
                        //         // Top-Right window
                        //         geo.w = halfW;
                        //         geo.x = GAP + halfW + GAP;
                        //         geo.y = GAP;
                        //     } else {
                        //         // Bottom full-width window (index 2)
                        //         geo.w = fullW;
                        //         geo.x = GAP;
                        //         geo.y = GAP + halfH + GAP;
                        //     }
                        // } else {
                        //     // 4 windows: standard 2x2 grid quadrants
                        //     const cols = 2;
                        //     const rows = 2;
                        //     const availableW = vw - (GAP * (cols + 1));
                        //     const availableH = vh - DOCK - (GAP * (rows + 1));

                        //     geo.w = Math.max(MIN_W, Math.floor(availableW / cols));
                        //     geo.h = Math.max(MIN_H, Math.floor(availableH / rows));

                        //     const colIndex = index % 2;
                        //     const rowIndex = Math.floor(index / 2);

                        //     geo.x = GAP + colIndex * (geo.w + GAP);
                        //     geo.y = GAP + rowIndex * (geo.h + GAP);
                        // }
                        // else {
                        //     // 3 or 4 windows: 2x2 grid quadrants
                        //     const cols = 2;
                        //     const rows = 2;
                        //     const availableW = vw - (GAP * (cols + 1));
                        //     const availableH = vh - DOCK - (GAP * (rows + 1));

                        //     geo.w = Math.max(MIN_W, Math.floor(availableW / cols));
                        //     geo.h = Math.max(MIN_H, Math.floor(availableH / rows));

                        //     const colIndex = index % 2;
                        //     const rowIndex = Math.floor(index / 2);

                        //     geo.x = GAP + colIndex * (geo.w + GAP);
                        //     geo.y = GAP + rowIndex * (geo.h + GAP);
                        // }

                        // wm.add({
                        //     id: this.id,
                        //     title: this.title,
                        //     close: () => this.closeWindow()
                        // });
                        // if (cfg.minimized) wm.minimize(this.id);

                        // Install the first animation frame before Alpine removes x-cloak.
                        if (!cfg.minimized) {
                            animate(rootEl, [{
                                opacity: 0,
                                translate: '0 8px',
                            }, {
                                opacity: 1,
                                translate: 'none',
                            }], 180);
                        }
                    },

                    destroy() {
                        layoutAnimation?.cancel();
                        if (raf) cancelAnimationFrame(raf);
                        clearTimeout(coolTimer);
                        if (rootEl) {
                            rootEl.removeEventListener('pointerover', this._over);
                            rootEl.removeEventListener('pointerleave', this._leave);
                        }
                        rootEl = null;
                        if (this._mq) this._mq.removeEventListener('change', this._mqh);
                        window.removeEventListener('rw-tile', this._tile);
                        Alpine.store('wm').remove(this.id);
                    },

                    // ----- state helpers -----
                    get item() {
                        return Alpine.store('wm').find(this.id) || {};
                    },
                    get minimized() {
                        return !!this.item.minimized;
                    },
                    get visible() {
                        return !this.closed && !this.minimized;
                    },
                    get active() {
                        return Alpine.store('wm').active === this.id && !this.minimized;
                    },
                    get fullscreen() {
                        return this.maximized || this.mobile;
                    },

                    // NOTE: this must be an OBJECT. Alpine applies a string :style with setAttribute('style', ...),
                    // which erases the display:none that x-show put on minimized windows.
                    get frameStyle() {
                        if (this.closed && closingFrameStyle) return closingFrameStyle;
                        if (this.minimized && minimizedFrameStyle) return minimizedFrameStyle;
                        this.rev; // re-evaluate after move / resize
                        const wm = Alpine.store('wm');
                        const list = wm.list.filter(w => !w.minimized);
                        const total = list.length;
                        const index = list.findIndex(w => w.id === this.id);
                        const z = String(this.item.z || Z_BASE);

                        if (this.mobile) return { 'z-index': z };

                        if (this.fullscreen) {
                            return {
                                left: GAP + 'px',
                                right: GAP + 'px',
                                top: GAP + 'px',
                                height: `calc(${this.dvh ? '100dvh' : '100vh'} - ${GAP * 2 + DOCK}px)`,
                                'z-index': z,
                            };
                        }

                        if (this.custom && this.customVer === wm.layoutVersion) {
                            return {
                                left: geo.x + 'px',
                                top: geo.y + 'px',
                                width: geo.w + 'px',
                                height: geo.h + 'px',
                                'z-index': z,
                            };
                        }

                        const vw = window.innerWidth,
                            vh = window.innerHeight;
                        let x = GAP,
                            y = GAP,
                            w = 800,
                            h = 600;

                        // --- LIVE REACTIVE TILING ENGINE ---
                        if (total === 1 || index === -1) {
                            // 1 Window: Centered comfortable view
                            w = clamp(cfg.width, MIN_W, 900);
                            h = clamp(cfg.height, MIN_H, vh - DOCK - 100);
                            x = Math.round((vw - w) / 2);
                            y = GAP + 20;
                        } else if (total === 2) {
                            // 2 Windows: 2 wide columns side-by-side
                            const cols = 2;
                            const availableW = vw - (GAP * (cols + 1));
                            w = Math.max(MIN_W, Math.floor(availableW / cols));
                            h = vh - DOCK - (GAP * 2);
                            x = GAP + (index * (w + GAP));
                            y = GAP;
                        } else if (total === 3) {
                            // 3 Windows: 2 side-by-side on top row, 1 full-width on bottom row
                            const availableW = vw - (GAP * 3);
                            const availableH = vh - DOCK - (GAP * 3);
                            const halfW = Math.max(MIN_W, Math.floor(availableW / 2));
                            const fullW = vw - (GAP * 2);
                            const halfH = Math.max(MIN_H, Math.floor(availableH / 2));

                            h = halfH;

                            if (index === 0) {
                                w = halfW;
                                x = GAP;
                                y = GAP;
                            } else if (index === 1) {
                                w = halfW;
                                x = GAP + halfW + GAP;
                                y = GAP;
                            } else {
                                w = fullW;
                                x = GAP;
                                y = GAP + halfH + GAP;
                            }
                        } else {
                            // 4 Windows: 2x2 grid quadrants
                            const cols = 2,
                                rows = 2;
                            const availableW = vw - (GAP * (cols + 1));
                            const availableH = vh - DOCK - (GAP * (rows + 1));
                            w = Math.max(MIN_W, Math.floor(availableW / cols));
                            h = Math.max(MIN_H, Math.floor(availableH / rows));

                            const colIndex = index % 2;
                            const rowIndex = Math.floor(index / 2);
                            x = GAP + colIndex * (w + GAP);
                            y = GAP + rowIndex * (h + GAP);
                        }

                        return {
                            left: x + 'px',
                            top: y + 'px',
                            width: w + 'px',
                            height: h + 'px',
                            'z-index': z,
                        };
                    },

                    // ----- actions -----
                    focus() {
                        const wm = Alpine.store('wm');
                        if (wm.active !== this.id || this.minimized) wm.bring(this.id);
                    },
                    minimize() {
                        Alpine.store('wm').minimize(this.id);
                    },
                    toggleMax() {
                        layoutAnimation?.cancel();
                        this.maximized = !this.maximized;
                        this.focus();
                        // a tiny "settle" instead of animating the size (animating size re-lays-out the table)
                        animate(rootEl, [{
                            opacity: .85,
                            scale: .985
                        }, {
                            opacity: 1,
                            scale: 1
                        }], 140);
                    },
                    onHeaderDblClick(e) {
                        if (this.mobile || e.target.closest('[data-rw-no-drag]')) return;
                        this.toggleMax();
                    },

                    // Close: hide the window and its dock chip immediately, then tell the server.
                    // The user never waits for the network round trip.
                    closeWindow(opts = {}) {
                        if (this.closed) return;
                        closingFrameStyle = this.frameStyle;
                        this.closed = true;
                        // Close all clears the dock and notifies the server after all frames are frozen.
                        if (opts.quiet) return;
                        Alpine.store('wm').remove(this.id, { animateLayout: true });

                        // Keep the surviving cards in place when Livewire removes this one.
                        const card = rootEl.closest('[data-rw-card]') ?? rootEl;
                        const parent = card.parentElement;
                        if (parent && parent.lastElementChild !== card) {
                            Alpine.mutateDom(() => parent.appendChild(card));
                        }

                        try {
                            this.$wire.dispatch('close-window', {
                                windowId: this.id
                            });
                        } catch (_) {}
                    },

                    prepareLayoutMove(animateResize) {
                        if (!this.visible || this.fullscreen || op || !rootEl?.animate) return;

                        const before = rootEl.getBoundingClientRect();
                        if (!before.width || !before.height) return;
                        layoutAnimation?.cancel();

                        return () => {
                            if (!this.visible || this.fullscreen || op || !rootEl) return;
                            // The layout state already has the destination, even if Alpine has
                            // not yet written the new coordinates to the frame.
                            const target = this.frameStyle;
                            const after = {
                                left: parseFloat(target.left),
                                top: parseFloat(target.top),
                                width: parseFloat(target.width),
                                height: parseFloat(target.height),
                            };
                            if (!after.width || !after.height) return;

                            const x = before.left - after.left;
                            const y = before.top - after.top;
                            const resizing = animateResize && (before.width !== after.width || before.height !== after.height);
                            if (!x && !y && !resizing) return;

                            const frames = [{ translate: `${x}px ${y}px` }, { translate: 'none' }];
                            if (resizing) {
                                // Animate the edges at a constant rendering size so text stays sharp.
                                const width = Math.max(before.width, after.width);
                                const height = Math.max(before.height, after.height);
                                [before, after].forEach((bounds, index) => {
                                    Object.assign(frames[index], {
                                        width: width + 'px',
                                        height: height + 'px',
                                        clipPath: `inset(0 ${width - bounds.width}px ${height - bounds.height}px 0 round 14px)`,
                                    });
                                });
                            }

                            return () => {
                                layoutAnimation = animate(rootEl, frames, 220);
                            };
                        };
                    },

                    freezeBeforeMinimize() {
                        minimizedFrameStyle = this.frameStyle;
                        if (layoutAnimation?.playState !== 'running') return;

                        const { left, top } = rootEl.getBoundingClientRect();
                        minimizedFrameStyle = { ...minimizedFrameStyle, left: left + 'px', top: top + 'px' };
                        layoutAnimation.cancel();
                    },

                    // keep the title bar reachable, e.g. after the browser window shrinks
                    clamp() {
                        const vw = window.innerWidth,
                            vh = window.innerHeight;
                        geo.w = clamp(geo.w, MIN_W, vw - GAP * 2);
                        geo.h = clamp(geo.h, MIN_H, vh - DOCK - GAP);
                        geo.x = clamp(geo.x, 120 - geo.w, vw - 120);
                        geo.y = clamp(geo.y, 0, vh - DOCK - HEAD);
                        this.rev++;
                    },

                    // ----- gestures -----
                    syncGeo() {
                        const wm = Alpine.store('wm');
                        if (this.custom && this.customVer === wm.layoutVersion) return;
                        geo.x = rootEl.offsetLeft;
                        geo.y = rootEl.offsetTop;
                        geo.w = rootEl.offsetWidth;
                        geo.h = rootEl.offsetHeight;
                        this.custom = true;
                        this.customVer = wm.layoutVersion;
                    },

                    startDrag(e) {
                        if (this.fullscreen || e.button !== 0 || e.target.closest('[data-rw-no-drag]'))
                            return;
                        this.focus();
                        this.syncGeo();
                        begin(this, e, e.currentTarget, 'drag');
                    },

                    startResize(e) {
                        const handle = e.target.closest('[data-dir]');
                        if (!handle || this.fullscreen || e.button !== 0) return;
                        e.preventDefault();
                        e.stopPropagation();
                        this.focus();
                        this.syncGeo();
                        begin(this, e, handle, 'resize', handle.dataset.dir);
                    },
                };
            });
        }

        // Alpine may not be running yet (normal page load) or already be running (wire:navigate)
        if (window.Alpine) register();
        else document.addEventListener('alpine:init', register);
    })();
</script>

@include('crs.filament.pages.reports.window-scrollbar')
