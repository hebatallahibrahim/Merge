@props([
    'actions' => [],
    'controls' => null,
    'bulkActionsTarget' => null,
    'partial' => null,
])

@php
    use Filament\Support\Facades\FilamentView;
    use Filament\View\PanelsRenderHook;

    $heading = $this->getHeading();
    $subheading = $this->getSubheading();
    $breadcrumbs = filament()->hasBreadcrumbs() ? $this->getBreadcrumbs() : [];

    // The bar exists only when at least one action is visible for this user/context.
    $visibleActions = array_filter($actions, fn ($action): bool => $action->isVisible());
    $hasVisibleActions = $visibleActions !== [];
@endphp

@if ($hasVisibleActions || $breadcrumbs || filled($heading) || filled($subheading) || filled($controls) || $bulkActionsTarget)
    <header class="fi-page-chrome" @if ($partial) wire:partial="{{ $partial }}" @endif>
        @if ($bulkActionsTarget)
            <div id="{{ $bulkActionsTarget }}" class="contents" wire:ignore></div>
        @endif

        @if ($hasVisibleActions)
            <div class="fi-page-chrome-actions">
                @if ($breadcrumbs)
                    <x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" />
                @endif

                <div class="fi-action-bar">
                    <x-filament::actions :actions="$visibleActions" alignment="left" />
                </div>
            </div>
        @endif

        @if ((! $hasVisibleActions && $breadcrumbs) || filled($heading) || filled($subheading) || filled($controls))
            <div class="fi-header fi-page-chrome-header">
                <div class="fi-page-chrome-header-main">
                    @if (! $hasVisibleActions && $breadcrumbs)
                        <x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" />
                    @endif

                    {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_BEFORE, scopes: $this->getRenderHookScopes()) }}

                    @if (filled($heading))
                        <h1 class="fi-header-heading">{{ $heading }}</h1>
                    @endif

                    {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_AFTER, scopes: $this->getRenderHookScopes()) }}

                    @if (filled($subheading))
                        <p class="fi-header-subheading">{{ $subheading }}</p>
                    @endif
                </div>

                @if (filled($controls))
                    <div class="fi-page-chrome-header-controls">
                        {{ $controls }}
                    </div>
                @endif
            </div>
        @endif
    </header>
@endif
