{{--
    Window-scoped sticky horizontal scrollbar (.sticky-hscroll2).
    Include this ONCE on the host page (for example inside report-windows-dock.blade.php),
    NOT inside the window card: scripts inside a window that Livewire adds later are not executed.
--}}
<style>
    /* 1. Window-scoped sticky horizontal scrollbar */
    .rw-frame .sticky-hscroll2 {
        position: sticky;
        bottom: 0;
        left: 0;
        right: 0;
        height: 16px;
        overflow-x: auto;
        overflow-y: hidden;
        z-index: 40;
        display: none;
        background: #ffffff !important;
        /* Solid light mode */
        border-top: 1px solid rgb(229 231 235);
        flex-shrink: 0;
        margin-top: auto;
    }

    .dark .rw-frame .sticky-hscroll2 {
        background: #18181b !important;
        /* Solid dark mode */
        border-top-color: rgb(63 63 70);
    }

    .rw-frame .sticky-hscroll2>div {
        height: 1px;
    }

    /* No easing on either side: with scroll-behavior: smooth the table would "chase" the bar, and the
       two would keep correcting each other (the jerky, stuttering movement). */
    .rw-frame .sticky-hscroll2,
    .rw-frame .fi-ta-content,
    .rw-frame .fi-ta-content-ctn {
        scroll-behavior: auto !important;
        overscroll-behavior-x: contain;
    }

    /* 2. Force Filament table container to allow horizontal scrolling while hiding native bar */
    .rw-frame .fi-ta-content,
    .rw-frame .fi-ta-content-ctn {
        overflow-x: auto !important;
        scrollbar-width: none !important;
    }

    .rw-frame .fi-ta-content::-webkit-scrollbar,
    .rw-frame .fi-ta-content-ctn::-webkit-scrollbar {
        display: none !important;
        width: 0px !important;
        height: 0px !important;
    }

    /* 3. Window body layout.
          No padding-bottom: a sticky element is measured from the padding edge, so padding here
          would leave a gap under the bar (it would float above the bottom of the window). */
    .rw-frame .rw-body {
        display: flex;
        flex-direction: column;
        overflow-y: auto !important;
        overflow-x: hidden !important;
        position: relative;
        /* padding-bottom: 0 !important; */
    }

    /* the breathing room that padding used to give, now above the bar instead */
    .rw-frame .rw-body>.fi-ta {
        margin-bottom: .75rem;
    }
</style>

<script>
    (function() {
        if (window.__rwStickyHScroll) return;
        window.__rwStickyHScroll = true;

        const SELECTOR = '.fi-ta-content, .fi-ta-content-ctn';
        const INPUTS = ['pointerdown', 'wheel', 'touchstart'];
        const root = document.documentElement;

        // One state object per window, so every window keeps its own table + bar pair
        const states = new WeakMap();
        const watched = new WeakSet();

        // Plain assignment is instant because the CSS above sets scroll-behavior: auto !important.
        // (Cheaper than scrollTo({ behavior }) on every scroll event.)
        const jump = (node, left) => {
            node.scrollLeft = left;
        };

        let pressed = null; // the window whose bar the mouse is currently holding

        function stateFor(bar) {
            let st = states.get(bar);
            if (st) return st;

            st = {
                el: null,
                owner: null,
                timer: 0
            };

            // Whoever the user is moving drives the other one. While the mouse button is held on the bar,
            // that side keeps ownership a little longer, so a pause in the drag can't hand control back.
            st.hold = (who) => {
                st.owner = who;
                clearTimeout(st.timer);
                st.timer = setTimeout(() => {
                    st.owner = null;
                    if (pressed === st) pressed = null;
                }, pressed === st ? 600 : 250);
            };

            const onBar = () => {
                if (!st.el || st.owner === 'el') return;
                st.hold('bar');
                if (Math.abs(st.el.scrollLeft - bar.scrollLeft) >= 1) jump(st.el, bar.scrollLeft);
            };
            const onEl = () => {
                if (!st.el || st.owner === 'bar') return;
                st.hold('el');
                if (Math.abs(bar.scrollLeft - st.el.scrollLeft) >= 1) jump(bar, st.el.scrollLeft);
            };
            const barDown = () => {
                pressed = st;
                st.hold('bar');
            };
            const barInput = () => st.hold('bar');
            const elInput = () => st.hold('el');

            // the bar is bound exactly once ...
            bar.addEventListener('scroll', onBar, {
                passive: true
            });
            bar.addEventListener('pointerdown', barDown, {
                passive: true
            });
            ['wheel', 'touchstart'].forEach((t) => bar.addEventListener(t, barInput, {
                passive: true
            }));

            // ... and the table side is re-bound whenever Livewire swaps the table element,
            // removing the old listeners first so they never pile up
            st.bind = (el) => {
                if (el === st.el) return;
                if (st.el) {
                    st.el.removeEventListener('scroll', onEl);
                    INPUTS.forEach((t) => st.el.removeEventListener(t, elInput));
                }
                st.el = el;
                if (el) {
                    el.addEventListener('scroll', onEl, {
                        passive: true
                    });
                    INPUTS.forEach((t) => el.addEventListener(t, elInput, {
                        passive: true
                    }));
                }
            };

            states.set(bar, st);
            return st;
        }

        // mouse released (the bar keeps ownership for a moment so the last scroll events settle)
        const release = () => {
            if (pressed) {
                const st = pressed;
                pressed = null;
                st.hold('bar');
            }
            // a window was just dragged / resized: measure once now (updates were paused meanwhile)
            if (deferred) {
                deferred = false;
                queue();
            }
        };
        document.addEventListener('pointerup', release, true);
        document.addEventListener('pointercancel', release, true);

        // ---- work queue: only windows that actually changed are measured ----
        let dirty = new Set(); // frames to re-measure; empty set + all = true means "every frame"
        let all = false;
        let queued = false;
        let deferred = false;

        function queue(frame) {
            if (frame) dirty.add(frame);
            else all = true;
            if (queued) return;
            queued = true;
            requestAnimationFrame(run);
        }

        function run() {
            queued = false;

            // never measure while a window is being dragged / resized
            if (root.classList.contains('rw-dragging')) {
                deferred = true;
                return;
            }

            const frames = all ? Array.from(document.querySelectorAll('.rw-frame')) : Array.from(dirty);
            dirty = new Set();
            all = false;
            frames.forEach(update);
        }

        // Resizing / maximizing / restoring a window changes how much of the table is visible
        const resizeObserver = new ResizeObserver((entries) => {
            entries.forEach((e) => queue(e.target.closest('.rw-frame')));
        });

        function update(frame) {
            if (!frame || !frame.isConnected) return;

            const bar = frame.querySelector('.sticky-hscroll2');
            const inner = bar ? bar.firstElementChild : null;
            if (!bar || !inner) return;

            // minimized / closed windows are display:none: nothing to measure
            if (frame.style.display === 'none') return;

            const body = frame.querySelector('.rw-body');
            if (body && !watched.has(body)) {
                watched.add(body);
                resizeObserver.observe(body);
            }

            // The scroller is whichever candidate really overflows (not just the first match)
            const candidates = Array.from(frame.querySelectorAll(SELECTOR));
            const el = candidates.find((c) => c.scrollWidth > c.clientWidth + 1) || candidates[0] || null;

            const st = stateFor(bar);
            st.bind(el);

            // nothing to scroll sideways
            if (!el || el.clientWidth === 0 || el.scrollWidth <= el.clientWidth + 1) {
                if (bar.style.display !== 'none') bar.style.display = 'none';
                return;
            }

            if (bar.style.display !== 'block') bar.style.display = 'block';

            // write only when something changed (every style write can cost a layout pass)
            const w = el.clientWidth + 'px',
                iw = el.scrollWidth + 'px';
            if (bar.style.width !== w) bar.style.width = w;
            if (inner.style.width !== iw) inner.style.width = iw;

            // never reposition the bar while somebody is scrolling: that was the snap-back
            if (st.owner === null && Math.abs(bar.scrollLeft - el.scrollLeft) >= 1) {
                jump(bar, el.scrollLeft);
            }
        }

        window.addEventListener('resize', () => queue());
        document.addEventListener('livewire:navigated', () => queue());
        document.addEventListener('livewire:initialized', () => queue());

        // New windows and table swaps (pagination, search, sorting ...). The observer looks at the whole
        // page, but each change is filtered in a few microseconds: only changes INSIDE a window, or a
        // window being added, cause any work, and only for that window.
        new MutationObserver((records) => {
            for (const r of records) {
                const t = r.target;
                if (!t || t.nodeType !== 1) continue;

                const frame = t.closest('.rw-frame');
                if (frame) {
                    // ignore this script's own bar and the scrolling bar's contents
                    if (t.closest('.sticky-hscroll2')) continue;
                    queue(frame);
                    continue;
                }

                for (const n of r.addedNodes) {
                    if (n.nodeType !== 1) continue;
                    if (n.matches('.rw-frame')) queue(n);
                    else if (n.querySelector) n.querySelectorAll('.rw-frame').forEach((f) => queue(f));
                }
            }
        }).observe(document.documentElement, {
            // NOT document.body: with wire:navigate (SPA mode) Livewire replaces the <body> element on every
            // page change, and an observer attached to the old body keeps watching a detached node.
            // <html> survives navigation, so windows created after you arrived on the page are still seen.
            childList: true,
            subtree: true
        });

        queue();
    })();
</script>
