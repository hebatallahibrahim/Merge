{{-- "Main Menu / Projects / Add New Project", beside the logo, as the CRS breadcrumb reads. --}}
@php($trail = \App\Filament\Support\TopMenu::trail())

<div class="wms-menu-trail">
    <a {{ \Filament\Support\generate_href_html(filament()->getHomeUrl()) }}>Main Menu</a>
    @foreach ($trail as $step)
        <span class="wms-menu-trail-sep">/</span>
        <span @class(['wms-menu-trail-here' => $loop->last])>{{ $step }}</span>
    @endforeach
</div>
