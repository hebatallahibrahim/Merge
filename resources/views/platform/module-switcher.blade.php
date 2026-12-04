{{--
    Top bar of both panels, by the logo: "Water Wells | CRS", the module in
    use highlighted, the other one click away. A ⊞ icon with a menu was too
    hidden for staff (client, 4 December 2026). Only for people who open both.
    Styled here, not in a theme: the two panels build separate stylesheets.
--}}
@php
    $user = auth()->user();
    $modules = $user instanceof \App\Models\User ? $user->modules() : [];
    $current = filament()->getCurrentPanel()?->getId();
    // Always in the same order, whichever module is open.
    $ordered = array_values(array_filter(
        [\App\Platform\Module::Wells, \App\Platform\Module::Crs],
        fn (\App\Platform\Module $m): bool => in_array($m, $modules, true),
    ));
@endphp

@if (count($ordered) > 1)
    <style>
        .platform-switch {
            display: inline-flex;
            flex: none;
            align-items: center;
            gap: 2px;
            margin-inline: 0.5rem;
            padding: 3px;
            border-radius: 9999px;
            border: 1px solid #e8e4da;
            background-color: #ffffff;
        }

        .platform-switch-tab {
            padding: 0.3125rem 0.875rem;
            border-radius: 9999px;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.25rem;
            white-space: nowrap;
            color: #403a31;
            transition: background-color 150ms;
        }

        a.platform-switch-tab:hover {
            background-color: #f5f0e3;
        }

        .platform-switch-tab.is-current {
            background-color: #ffc900;
            color: #1f1f1f;
        }
    </style>

    <nav class="platform-switch" aria-label="Switch module">
        @foreach ($ordered as $module)
            @if ($module->value === $current)
                <span class="platform-switch-tab is-current" aria-current="page">{{ $module->shortLabel() }}</span>
            @else
                <a href="{{ $module->url() }}" class="platform-switch-tab" title="Go to {{ $module->label() }}">{{ $module->shortLabel() }}</a>
            @endif
        @endforeach
    </nav>
@endif
