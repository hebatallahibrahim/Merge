<style>
    /* ==========================================================
   CATEGORY TREE TABLE
   ========================================================== */

    .fi-ta-table td.category-tree-cell {
        min-width: 15rem;
        vertical-align: middle;
    }

    .category-tree-node {
        display: flex;
        align-items: center;
        gap: .5rem;
        min-height: 1.5rem;
        padding-inline-start: var(--category-indent);
    }

    .category-tree__branch {
        flex: 0 0 .625rem;
        height: .625rem;
        margin-block-start: -.375rem;
        border-inline-start: 1px solid #94a3b8;
        border-block-end: 1px solid #94a3b8;
        border-end-start-radius: .1875rem;
    }

    .category-tree__marker {
        display: inline-block;
        flex-shrink: 0;
    }

    .category-tree-node--sector .category-tree__marker {
        width: 11px;
        height: 11px;
        border-radius: 3px;
        background: #d6a400;
        box-shadow: 0 0 0 3px rgba(214, 164, 0, .12);
    }

    .category-tree-node--subsector .category-tree__marker {
        width: 10px;
        height: 10px;
        border: 2px solid #d6a400;
        border-radius: 50%;
        background: white;
    }

    .category-tree-node--child .category-tree__marker {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #9ca3af;
    }

    /* ==========================================================
   CATEGORY LABELS
   ========================================================== */

    .category-tree__label {
        font-size: 13px;
        line-height: 1.5;
        white-space: nowrap;
        color: #475569;
    }

    .category-tree-node--sector .category-tree__label {
        font-size: 14px;
        font-weight: 700;
        color: #111827;
    }

    .category-tree-node--subsector .category-tree__label {
        font-weight: 600;
        color: #334155;
    }

    .category-tree-node--child .category-tree__label {
        font-weight: 500;
        color: #64748b;
    }

    /* ==========================================================
   DARK MODE
   ========================================================== */

    .dark .category-tree__branch {
        border-color: #64748b;
    }

    .dark .category-tree-node--sector .category-tree__label {
        color: #f9fafb;
    }

    .dark .category-tree-node--subsector .category-tree__label {
        color: #e5e7eb;
    }

    .dark .category-tree-node--child .category-tree__label {
        color: #9ca3af;
    }

    .dark .category-tree-node--subsector .category-tree__marker {
        background: #111827;
    }

    /* Do not override Filament selected-row backgrounds. */
</style>
<div>

    {{-- @include('components.crs.global-sticky-tables') --}}

    {{-- @include('crs.filament.components.select-all') --}}
</div>
