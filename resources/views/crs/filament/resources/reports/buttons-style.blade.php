<style>
    /* =====================================================================
       Report tabs (Filament ToggleButtons styled as tabs)
       - Fills the width on desktop, scrolls sideways on phones/tablets
       - Active tab: tinted top, amber bar that grows in from the centre
       - Light + dark mode, keyboard focus ring, reduced-motion safe
       ===================================================================== */

    .fi-tabs.fi-contained {
        padding-left: 1.4rem;
        padding-right: 1.4rem;

    }

    .custom-report-toggle {
        --crt-accent: #eab308;
        --crt-line: #e5e7eb;
        --crt-text: #6b7280;
        --crt-text-hover: #374151;
        --crt-hover-bg: rgba(0, 0, 0, .035);
        --crt-active-bg: #fffced;
        --crt-active-text: #856800;

        /* Makes this element the containing block of Filament's hidden radio inputs
           (they are position:absolute). Without it they sit outside the scroll area,
           are never clipped, and stretch the whole page sideways (the "empty space"
           and the page scrollbar, most visible when zooming in). */
        position: relative;

        width: 100%;
        /* Hard upper bound based on the screen, so even if a parent sizes itself to its
           content, the (wide, scrolling) strip can never stretch the page sideways. */
        max-width: min(100%, calc(100vw - 2rem));
        min-width: 0;
        /* margin-bottom: 1.5rem; */
        padding: 0;
        background: transparent;
        border-bottom: 1px solid var(--crt-line);

        /* The scroll container (works whether this class sits on the field wrapper
           or on the row of buttons itself) */
        flex-wrap: nowrap !important;
        /* no-op unless this element is itself the row */
        overflow-x: auto;
        overflow-y: hidden;
        -webkit-overflow-scrolling: touch;
        overscroll-behavior-x: contain;
        scroll-snap-type: x proximity;
        scrollbar-width: none;
        /* Firefox */
    }

    .custom-report-toggle::-webkit-scrollbar {
        display: none;
        /* Chrome / Safari */
    }

    .dark .custom-report-toggle {
        --crt-line: #27272a;
        --crt-text: #a1a1aa;
        --crt-text-hover: #e4e4e7;
        --crt-hover-bg: rgba(255, 255, 255, .05);
        --crt-active-bg: rgba(234, 179, 8, .12);
        --crt-active-text: #fde047;
    }

    /* ---------- Row of tabs ---------- */
    .custom-report-toggle .fi-fo-toggle-buttons,
    .custom-report-toggle .fi-fo-toggle-buttons-options,
    .custom-report-toggle .fi-grid {
        display: flex !important;
        flex-wrap: nowrap !important;
        flex: 1 0 auto;
        gap: 2px;
        width: 100%;
        min-width: max-content;
        /* never wrap or squash: the container scrolls instead */
        margin: 0;
        padding: 0;
        background: transparent;
    }

    /* Each option wrapper (if Filament renders one) */
    .custom-report-toggle .fi-fo-toggle-buttons>div,
    .custom-report-toggle .fi-fo-toggle-buttons-options>div {
        flex: 1 1 auto;
        display: flex;
    }

    /* ---------- Tab (inactive) ---------- */
    .custom-report-toggle label {
        position: relative;
        flex: 1 1 auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .5rem;
        min-width: 0;
        /* padding: .8rem 1.1rem; */

        font-size: .8125rem;
        font-weight: 600;
        line-height: 1.2;
        white-space: nowrap;
        text-align: center;

        color: var(--crt-text);
        background: transparent;
        border: 0;
        border-radius: .5rem .5rem 0 0;
        box-shadow: none;
        cursor: pointer;
        scroll-snap-align: center;
        transition: color .15s ease, background-color .15s ease;
    }

    .custom-report-toggle label svg {
        width: 1.1rem;
        height: 1.1rem;
        flex: none;
    }

    .custom-report-toggle label span {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        max-width: 100%;
    }

    .custom-report-toggle label:hover {
        color: var(--crt-text-hover);
        background-color: var(--crt-hover-bg);
    }

    /* ---------- Underline bar (grows from the centre when active) ---------- */
    .custom-report-toggle label::after {
        content: "";
        position: absolute;
        inset-inline: 0;
        bottom: -1px;
        /* sits on top of the container's bottom line */
        height: 3px;
        border-radius: 3px 3px 0 0;
        background: var(--crt-accent);
        transform: scaleX(0);
        transform-origin: center;
        transition: transform .25s cubic-bezier(.2, .8, .2, 1);
    }

    /* ---------- Tab (active) ---------- */
    .custom-report-toggle input:checked+label {
        color: var(--crt-active-text);
        background-color: var(--crt-active-bg);
    }

    .custom-report-toggle input:checked+label::after {
        transform: scaleX(1);
    }

    /* ---------- Keyboard focus ---------- */
    .custom-report-toggle input:focus-visible+label {
        outline: 2px solid var(--crt-accent);
        outline-offset: -2px;
    }

    /* ---------- Phones: one compact scrolling line ---------- */
    @media (max-width: 640px) {
        .custom-report-toggle {
            margin-bottom: .75rem;
        }

        .custom-report-toggle .fi-fo-toggle-buttons,
        .custom-report-toggle .fi-fo-toggle-buttons-options {
            gap: 0;
        }

        .custom-report-toggle .fi-fo-toggle-buttons>div,
        .custom-report-toggle .fi-fo-toggle-buttons-options>div,
        .custom-report-toggle label {
            flex: 0 0 auto !important;
        }

        .custom-report-toggle label {
            min-height: 42px;
            padding: .6rem .85rem;
            gap: .4rem;
        }

        .custom-report-toggle label svg {
            width: 1rem;
            height: 1rem;
        }
    }

    /* ---------- Mouse / small desktop screens: slim scrollbar, shown only on hover ---------- */
    @media (hover: hover) and (pointer: fine) {
        .custom-report-toggle {
            scrollbar-width: thin;
            scrollbar-color: transparent transparent;
            /* hidden until the cursor is over the tabs */
            transition: scrollbar-color .2s ease;
            cursor: grab;
        }

        .custom-report-toggle:hover,
        .custom-report-toggle.is-dragging {
            scrollbar-color: rgba(107, 114, 128, .5) transparent;
        }

        .custom-report-toggle.is-dragging {
            cursor: grabbing;
            scroll-snap-type: none;
            user-select: none;
        }

        .custom-report-toggle::-webkit-scrollbar {
            display: block;
            height: 6px;
        }

        .custom-report-toggle::-webkit-scrollbar-track {
            background: transparent;
        }

        .custom-report-toggle::-webkit-scrollbar-thumb {
            background: transparent;
            border-radius: 999px;
            transition: background-color .2s ease;
        }

        .custom-report-toggle:hover::-webkit-scrollbar-thumb,
        .custom-report-toggle.is-dragging::-webkit-scrollbar-thumb {
            background: rgba(107, 114, 128, .4);
        }

        .custom-report-toggle::-webkit-scrollbar-thumb:hover {
            background: rgba(107, 114, 128, .65);
        }
    }

    /* =====================================================================
       Variant "card": add the class  crt-card  next to  custom-report-toggle
       Active tab = rounded card with a soft shadow and a curved amber base
       ===================================================================== */
    .custom-report-toggle.crt-card {
        --crt-card-border: rgba(234, 179, 8, .28);
        --crt-card-shadow: 0 1px 3px rgba(133, 104, 0, .18), 0 1px 2px rgba(0, 0, 0, .06);

        /* inactive tabs = the same card, in gray */
        --crt-off-bg: #f3f4f6;
        --crt-off-bg-hover: #e5e7eb;
        --crt-off-border: rgba(107, 114, 128, .2);
        --crt-off-base: #d1d5db;
        --crt-off-base-hover: #9ca3af;
        --crt-off-shadow: 0 1px 2px rgba(0, 0, 0, .06);

        border-bottom: 0;
        /* room for the shadow, which overflow would otherwise clip */
        /* padding: .3rem .3rem .45rem; */
    }

    .dark .custom-report-toggle.crt-card {
        --crt-card-border: rgba(234, 179, 8, .35);
        --crt-card-shadow: 0 1px 3px rgba(0, 0, 0, .5);

        --crt-off-bg: rgba(255, 255, 255, .05);
        --crt-off-bg-hover: rgba(255, 255, 255, .1);
        --crt-off-border: rgba(255, 255, 255, .1);
        --crt-off-base: rgba(255, 255, 255, .2);
        --crt-off-base-hover: rgba(255, 255, 255, .35);
        --crt-off-shadow: 0 1px 2px rgba(0, 0, 0, .4);
    }

    .custom-report-toggle.crt-card .fi-fo-toggle-buttons,
    .custom-report-toggle.crt-card .fi-fo-toggle-buttons-options,
    .custom-report-toggle.crt-card .fi-grid {
        gap: .35rem;
    }

    .custom-report-toggle.crt-card label {
        border-radius: .75rem;
        /* transparent border keeps every tab the same size, so nothing jumps when selected */
        border: 1px solid var(--crt-off-border);
        border-bottom: 3px solid var(--crt-off-base);
        background-color: var(--crt-off-bg);
        box-shadow: var(--crt-off-shadow);
        transition: color .15s ease, background-color .15s ease, border-color .15s ease, box-shadow .15s ease;
    }

    .custom-report-toggle.crt-card label:hover {
        background-color: var(--crt-off-bg-hover);
        border-bottom-color: var(--crt-off-base-hover);
    }

    .custom-report-toggle.crt-card label::after {
        display: none;
        /* the curved bottom border replaces the bar */
    }

    .custom-report-toggle.crt-card input:checked+label {
        background-color: var(--crt-active-bg);
        border-color: var(--crt-card-border);
        border-bottom-color: var(--crt-accent);
        box-shadow: var(--crt-card-shadow);
    }

    @media (prefers-reduced-motion: reduce) {

        .custom-report-toggle label,
        .custom-report-toggle label::after {
            transition: none;
        }
    }
</style>

{{-- Optional: keeps the selected tab in view when the row is scrollable --}}
<script>
    (function() {
        if (window.__reportTabsScroll) return;
        window.__reportTabsScroll = true;

        // Scrolls only the tab strip itself (scrollIntoView could shift the whole page)
        const reveal = (input) => {
            const label = input && input.nextElementSibling;
            const box = input && input.closest('.custom-report-toggle');
            if (!label || !box || box.scrollWidth <= box.clientWidth) return;

            const l = label.getBoundingClientRect();
            const b = box.getBoundingClientRect();
            box.scrollTo({
                left: box.scrollLeft + (l.left - b.left) - (box.clientWidth - l.width) / 2,
                behavior: 'smooth',
            });
        };

        // When the user picks a tab
        document.addEventListener('change', (e) => {
            if (e.target.matches('.custom-report-toggle input')) reveal(e.target);
        });

        // Mouse wheel scrolls the tabs sideways (only while they overflow)
        document.addEventListener('wheel', (e) => {
            const el = e.target.closest && e.target.closest('.custom-report-toggle');
            if (!el || el.scrollWidth <= el.clientWidth || e.shiftKey) return;
            if (Math.abs(e.deltaX) > Math.abs(e.deltaY)) return; // trackpad already goes sideways

            const max = el.scrollWidth - el.clientWidth;
            const goingRight = e.deltaY > 0;
            if ((goingRight && el.scrollLeft >= max - 1) || (!goingRight && el.scrollLeft <= 0))
                return; // let the page scroll at the ends

            e.preventDefault();
            el.scrollLeft += e.deltaY;
        }, {
            passive: false
        });

        // Click-and-drag with a mouse
        let drag = null;
        document.addEventListener('pointerdown', (e) => {
            if (e.pointerType !== 'mouse' || e.button !== 0) return;
            const el = e.target.closest && e.target.closest('.custom-report-toggle');
            if (!el || el.scrollWidth <= el.clientWidth) return;
            drag = {
                el,
                x: e.clientX,
                left: el.scrollLeft,
                moved: false
            };
        });
        document.addEventListener('pointermove', (e) => {
            if (!drag) return;
            const dx = e.clientX - drag.x;
            if (!drag.moved && Math.abs(dx) > 5) {
                drag.moved = true;
                drag.el.classList.add('is-dragging');
            }
            if (drag.moved) drag.el.scrollLeft = drag.left - dx;
        });
        const endDrag = () => {
            if (!drag) return;
            const {
                el,
                moved
            } = drag;
            drag = null;
            el.classList.remove('is-dragging');
            if (moved) {
                // swallow the click that follows a drag so it doesn't switch tabs
                const stop = (ev) => {
                    ev.stopPropagation();
                    ev.preventDefault();
                };
                el.addEventListener('click', stop, {
                    capture: true,
                    once: true
                });
                setTimeout(() => el.removeEventListener('click', stop, {
                    capture: true
                }), 0);
            }
        };
        document.addEventListener('pointerup', endDrag);
        document.addEventListener('pointercancel', endDrag);

        // On first load / after Livewire navigation
        const initial = () => document
            .querySelectorAll('.custom-report-toggle input:checked')
            .forEach((i) => reveal(i));

        document.addEventListener('DOMContentLoaded', initial);
        document.addEventListener('livewire:navigated', initial);
    })();
</script>
@include('components.crs.global-sticky-tables')

@include('crs.filament.pages.reports.report-window-dock')
