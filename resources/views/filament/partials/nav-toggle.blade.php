{{-- Opens and closes the side menu, Gmail-style. The choice is kept in this browser. --}}
<button
    type="button"
    class="wms-nav-toggle"
    x-data="{ open: (() => { try { return localStorage.getItem('wms-nav-open') === '1' } catch (e) { return false } })() }"
    x-on:click="
        open = ! open;
        document.documentElement.classList.toggle('wms-nav-open', open);
        try { localStorage.setItem('wms-nav-open', open ? '1' : '0') } catch (e) {}
    "
    x-bind:aria-expanded="open.toString()"
    x-bind:title="open ? 'Hide menu names' : 'Show main menu'"
    aria-label="Main menu"
>
    <x-filament::icon icon="heroicon-o-bars-3" class="h-6 w-6" />
</button>
