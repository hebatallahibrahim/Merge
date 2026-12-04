<style>
    .fi-dropdown-panel {
        z-index: 9999;
    }

    /* ==========================================================================
       Sticky first columns while scrolling a table sideways

       Which columns stick depends on the table, and it is decided by the table's own markup
       (pure CSS, no script, so it is correct on the very first paint, after Livewire updates,
       after wire:navigate and inside windows):

         WITH bulk actions    -> the checkbox column AND the first data column stick
                                 (detected by a checkbox inside the first header cell)
         WITHOUT bulk actions -> only the first column sticks (e.g. Report History)

       Every rule is written twice, once per case:
         A = .fi-ta-table:has(> thead > tr > th:first-child input[type="checkbox"])
         B = .fi-ta-table:not(:has(> thead > tr > th:first-child input[type="checkbox"]))
       ========================================================================== */

    .fi-ta-table {
        --sticky-th-bg: #f9fafb;
        --sticky-td-bg: #ffffff;
        --sticky-td-hover: #f9fafb;
        --sticky-shadow: rgba(0, 0, 0, .06);
    }

    .dark .fi-ta-table {
        --sticky-th-bg: #111827;
        --sticky-td-bg: #111827;
        /* solid colour (#111827 + 4% white): a translucent background on a sticky cell would let the
           columns scrolling underneath show through while the row is hovered */
        --sticky-td-hover: #1b2130;
        --sticky-shadow: rgba(0, 0, 0, .35);
    }

    /* ---- which cells stick ---- */
    .fi-ta-table:has(> thead > tr > th:first-child input[type="checkbox"]) :is(th, td):nth-child(-n+2),
    .fi-ta-table:not(:has(> thead > tr > th:first-child input[type="checkbox"])) :is(th, td):first-child {
        position: sticky;
        z-index: 10;
    }

    /* ---- header cells ---- */
    .fi-ta-table:has(> thead > tr > th:first-child input[type="checkbox"]) th:nth-child(-n+2),
    .fi-ta-table:not(:has(> thead > tr > th:first-child input[type="checkbox"])) th:first-child {
        background-color: var(--sticky-th-bg);
    }

    /* ---- body cells ---- */
    .fi-ta-table:has(> thead > tr > th:first-child input[type="checkbox"]) td:nth-child(-n+2),
    .fi-ta-table:not(:has(> thead > tr > th:first-child input[type="checkbox"])) td:first-child {
        background-color: var(--sticky-td-bg);
        transition: background-color .15s ease-in-out;
    }

    /* keep the sticky cells in step with the row hover colour */
    .fi-ta-table:has(> thead > tr > th:first-child input[type="checkbox"]) tr:hover td:nth-child(-n+2),
    .fi-ta-table:not(:has(> thead > tr > th:first-child input[type="checkbox"])) tr:hover td:first-child {
        background-color: var(--sticky-td-hover);
    }

    /* ---- position and width ---- */

    /* A: checkbox column (fixed width) ... */
    .fi-ta-table:has(> thead > tr > th:first-child input[type="checkbox"]) th:nth-child(1),
    .fi-ta-table:has(> thead > tr > th:first-child input[type="checkbox"]) td:nth-child(1) {
        left: 0;
        width: 48px;
        min-width: 48px;
    }

    /* ... followed by the first data column */
    .fi-ta-table:has(> thead > tr > th:first-child input[type="checkbox"]) th:nth-child(2),
    .fi-ta-table:has(> thead > tr > th:first-child input[type="checkbox"]) td:nth-child(2) {
        left: 48px;
    }

    /* B: the first column keeps its natural width */
    .fi-ta-table:not(:has(> thead > tr > th:first-child input[type="checkbox"])) th:first-child,
    .fi-ta-table:not(:has(> thead > tr > th:first-child input[type="checkbox"])) td:first-child {
        left: 0;
    }

    /* ---- soft shadow on the right edge of the last sticky column, only once scrolled ---- */
    .table-scrolled .fi-ta-table:has(> thead > tr > th:first-child input[type="checkbox"]) th:nth-child(2)::after,
    .table-scrolled .fi-ta-table:has(> thead > tr > th:first-child input[type="checkbox"]) td:nth-child(2)::after,
    .table-scrolled .fi-ta-table:not(:has(> thead > tr > th:first-child input[type="checkbox"])) th:first-child::after,
    .table-scrolled .fi-ta-table:not(:has(> thead > tr > th:first-child input[type="checkbox"])) td:first-child::after {
        content: '';
        position: absolute;
        top: 0;
        right: -8px;
        width: 8px;
        height: 100%;
        background: linear-gradient(to right, var(--sticky-shadow), transparent);
        pointer-events: none;
    }

    /* ==========================================================
   Preserve Filament's selected row background on sticky cells
   ========================================================== */

    /* Light mode */
    .fi-ta-table tr.fi-selected {
        --sticky-td-bg: #f9fafb;
        --sticky-td-hover: #f9fafb;
    }

    /* Dark mode */
    .dark .fi-ta-table tr.fi-selected {
        --sticky-td-bg: #1d2432;
        --sticky-td-hover: #1d2432;
    }

    /* Deleted project rows have individual actions and no row-wide click target. */
    .deleted-projects-table .fi-ta-table > tbody > tr.fi-ta-row:hover {
        background-color: var(--sticky-td-hover);
    }

    .deleted-projects-table .fi-ta-table > tbody > tr.fi-ta-row.fi-selected {
        background-color: var(--sticky-td-bg);
    }

    /* --------------------------------------------- */
</style>

<script>
    // Adds .table-scrolled to the table container once it is scrolled sideways (used for the edge shadow).
    // Scroll events do not bubble, hence the capture phase.
    (function() {
        if (window.__stickyColsInit) return;
        window.__stickyColsInit = true;

        document.addEventListener('scroll', (e) => {
            const t = e.target;
            if (!t.classList || !(t.classList.contains('fi-ta-content-ctn') || t.classList.contains(
                    'fi-ta-content'))) return;

            const ctn = t.closest('.fi-ta-ctn');
            if (ctn) ctn.classList.toggle('table-scrolled', t.scrollLeft > 5);
        }, {
            capture: true,
            passive: true
        });
    })();
</script>
