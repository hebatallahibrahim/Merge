{{-- Keeps the sidebar pin state across refreshes, SPA navigation and tabs.
     Runs in <head>, before first paint, so there is no flash. --}}
{{-- <script>
    (function() {
        var KEY = 'filament_sidebar_pinned';

        function apply() {
            try {
                document.documentElement.toggleAttribute(
                    'data-sidebar-pinned',
                    localStorage.getItem(KEY) === 'true'
                );
            } catch (e) {}
        }

        // 1) Normal page load / refresh
        apply();

        // 2) Register the listeners once only (head scripts can re-run on navigation)
        if (window.__sidebarPinBound) return;
        window.__sidebarPinBound = true;

        // 3) SPA navigation (wire:navigate / Filament ->spa())
        document.addEventListener('livewire:navigated', apply);

        // 4) Another tab pinned/unpinned the sidebar
        window.addEventListener('storage', function(e) {
            if (e.key === KEY) apply();
        });
    })();
</script> --}}

{{-- Keeps the sidebar pin state across refreshes, SPA navigation and tabs.
     Runs in <head>, before first paint, so there is no flash. --}}
<script>
    (function() {
        var KEY = 'filament_sidebar_pinned';

        function apply() {
            try {
                document.documentElement.toggleAttribute(
                    'data-sidebar-pinned',
                    localStorage.getItem(KEY) === 'true'
                );
            } catch (e) {}
        }

        // 1) Normal page load / refresh
        apply();

        // 2) Register the listeners once only (head scripts can re-run on navigation)
        if (window.__sidebarPinBound) return;
        window.__sidebarPinBound = true;

        // 3) SPA navigation (wire:navigate / Filament ->spa())
        document.addEventListener('livewire:navigated', apply);

        // 4) Another tab pinned/unpinned the sidebar
        window.addEventListener('storage', function(e) {
            if (e.key === KEY) apply();
        });

        // 5) Click outside the sidebar while pinned => unpin
        document.addEventListener('click', function(e) {
            var root = document.documentElement;
            if (!root.hasAttribute('data-sidebar-pinned')) return;
            if (!window.matchMedia('(min-width: 1024px)').matches) return;

            var t = e.target;
            if (!(t instanceof Element) || !t.isConnected) return;

            // Ignore clicks inside the sidebar and inside overlays/popups
            if (t.closest(
                    '[data-sidebar-pin-toggle], .fi-sidebar, .fi-modal, .fi-dropdown-panel, .tippy-box, .fi-no'
                    )) return;

            try {
                localStorage.setItem(KEY, 'false');
            } catch (err) {}
            root.removeAttribute('data-sidebar-pinned');
        });
    })();
</script>
