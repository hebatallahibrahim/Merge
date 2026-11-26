<style>
    .sticky-hscroll {
        position: fixed;
        bottom: 0;
        height: 16px;
        overflow-x: auto;
        overflow-y: hidden;
        z-index: 40;
        display: none;
        background: rgb(255 255 255 / .92);
        border-top: 1px solid rgb(229 231 235);
    }

    .dark .sticky-hscroll {
        background: rgb(17 24 39 / .92);
        border-top-color: rgb(31 41 55);
    }

    .sticky-hscroll>div {
        height: 1px;
    }
</style>

<script>
    (function() {
        if (window.__stickyHScrollInit) return;
        window.__stickyHScrollInit = true;

        // Filament v3 uses .fi-ta-content, v4 uses .fi-ta-content-ctn
        const SELECTOR = '.fi-ta-content, .fi-ta-content-ctn';
        const bars = new Map(); // scroller element -> { bar, inner }
        let locked = false;
        let queued = false;

        function ensureBar(el) {
            let entry = bars.get(el);
            if (entry) return entry;

            const bar = document.createElement('div');
            const inner = document.createElement('div');
            bar.className = 'sticky-hscroll';
            bar.appendChild(inner);
            document.body.appendChild(bar);

            bar.addEventListener('scroll', () => {
                if (locked) return;
                locked = true;
                el.scrollLeft = bar.scrollLeft;
                requestAnimationFrame(() => (locked = false));
            });
            el.addEventListener('scroll', () => {
                if (locked) return;
                locked = true;
                bar.scrollLeft = el.scrollLeft;
                requestAnimationFrame(() => (locked = false));
            }, {
                passive: true
            });

            entry = {
                bar,
                inner
            };
            bars.set(el, entry);
            return entry;
        }

        function update() {

            queued = false;

            // remove bars whose table was removed from the DOM
            for (const [el, {
                    bar
                }] of bars) {
                if (!el.isConnected) {
                    bar.remove();
                    bars.delete(el);
                }
            }

            document.querySelectorAll(SELECTOR).forEach((el) => {
                // Tables inside a window have their own scrollbar (window-scrollbar partial).
                // data-own-hscroll lets any future container opt out the same way.
                if (el.closest('.rw-frame, [data-own-hscroll]')) {
                    const stale = bars.get(el);
                    if (stale) {
                        stale.bar.remove();
                        bars.delete(el);
                    }
                    return;
                }
                const overflows = el.scrollWidth > el.clientWidth + 1;
                if (!overflows) {
                    bars.get(el)?.bar.style.setProperty('display', 'none');
                    return;
                }

                const {
                    bar,
                    inner
                } = ensureBar(el);
                const rect = el.getBoundingClientRect();
                const vh = window.innerHeight;

                // show only when the table is on screen but its bottom edge
                // (where the native scrollbar lives) is below the viewport
                const show = rect.top < vh - 60 && rect.bottom > vh;

                bar.style.display = show ? 'block' : 'none';
                if (!show) return;

                bar.style.left = rect.left + 'px';
                bar.style.width = rect.width + 'px';
                inner.style.width = el.scrollWidth + 'px';
                if (Math.abs(bar.scrollLeft - el.scrollLeft) > 1) {
                    bar.scrollLeft = el.scrollLeft;
                }
            });
        }

        function queue() {
            if (queued) return;
            queued = true;
            requestAnimationFrame(update);
        }

        window.addEventListener('scroll', queue, {
            passive: true,
            capture: true
        });
        window.addEventListener('resize', queue);
        document.addEventListener('livewire:navigated', queue);
        document.addEventListener('livewire:initialized', queue);
        new MutationObserver(queue).observe(document.body, {
            childList: true,
            subtree: true
        });

        queue();
    })();
</script>
