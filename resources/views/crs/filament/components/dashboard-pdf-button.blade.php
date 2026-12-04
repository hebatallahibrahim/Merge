<button
    type="button"
    class="dashboard-pdf-button"
    x-data="{ preparing: false }"
    x-bind:disabled="preparing"
    x-bind:aria-busy="preparing"
    x-on:click="
        if (preparing) return;

        preparing = true;
        const sector = $el.closest('.dashboard-filters-page')?.querySelector('[data-dashboard-sector-fund]');

        try {
            await $wire.mountAction(@js($action->getName()), { fund: sector?.dataset.dashboardSectorFund ?? 'all' });
        } finally {
            preparing = false;
        }
    "
>
    <span class="dashboard-pdf-button-icon" aria-hidden="true">
        <x-filament::icon :icon="$action->getIcon()" x-show="!preparing" />
        <x-filament::loading-indicator x-cloak x-show="preparing" />
    </span>
    <span x-show="!preparing">{{ $action->getLabel() }}</span>
    <span x-cloak x-show="preparing">Preparing PDF…</span>
</button>

@assets
    <style>
        .dashboard-pdf-button {
            display: inline-flex;
            align-items: center;
            gap: 0.625rem;
            min-block-size: 2.75rem;
            min-inline-size: 10.75rem;
            padding: 0.3125rem 0.75rem 0.3125rem 0.375rem;
            border: 1px solid #e5e1d7;
            border-radius: 0.625rem;
            background: #fffefa;
            color: #292722;
            box-shadow: 0 1px 2px rgb(41 39 34 / 7%);
            cursor: pointer;
            font-size: 0.875rem;
            font-weight: 600;
            line-height: 1.25rem;
            white-space: nowrap;
            transition: background-color 150ms ease, box-shadow 150ms ease;
        }

        .dashboard-pdf-button:enabled:hover {
            background: #fff8e7;
            box-shadow: 0 2px 5px rgb(41 39 34 / 12%);
        }

        .dashboard-pdf-button:focus-visible {
            outline: 2px solid #987200;
            outline-offset: 2px;
        }

        .dashboard-pdf-button:disabled {
            cursor: progress;
        }

        .dashboard-pdf-button-icon {
            display: grid;
            flex: 0 0 auto;
            place-items: center;
            inline-size: 2rem;
            block-size: 2rem;
            border-radius: 0.375rem;
            background: #fff0c2;
            color: #825500;
        }

        .dashboard-pdf-button-icon svg {
            inline-size: 1.125rem;
            block-size: 1.125rem;
        }

        @media (prefers-reduced-motion: reduce) {
            .dashboard-pdf-button { transition: none; }
            .dashboard-pdf-button-icon svg { animation: none; }
        }
    </style>
@endassets
