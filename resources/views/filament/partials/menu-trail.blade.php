{{-- "Main menu / Projects", beside the logo, as in the CRS dashboard. --}}
@php($group = \App\Filament\Support\TopMenu::activeGroup())

<div class="wms-menu-trail">
    <a {{ \Filament\Support\generate_href_html(filament()->getHomeUrl()) }}>Main Menu</a>
    @if ($group)
        <span class="wms-menu-trail-sep">/</span>
        <span class="wms-menu-trail-here">{{ $group }}</span>
    @endif
</div>
