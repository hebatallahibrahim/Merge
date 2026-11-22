{{-- The pages behind the choose-location email, opened by a partner or office without logging in. Nothing here comes from the back office's styling. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · {{ $charity }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f6f5f1; color: #1f2937; font: 16px/1.55 "Segoe UI", system-ui, Arial, sans-serif; }
        .wrap { max-width: 640px; margin: 0 auto; padding: 32px 16px 48px; }
        .brand { display: flex; align-items: center; gap: 10px; margin-bottom: 20px; font-weight: 600; }
        .brand img { height: 40px; }
        .card { background: #fff; border-radius: 14px; padding: 28px 24px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        h1 { margin: 0 0 8px; font-size: 1.5rem; line-height: 1.25; }
        p { margin: 0 0 14px; }
        .muted { color: #6b7280; font-size: .925rem; }
        .ref { display: inline-block; background: #fff6d6; border-radius: 6px; padding: 2px 8px; font-weight: 600; font-size: .9rem; }
        .countries { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; margin: 18px 0; }
        .country input { position: absolute; opacity: 0; pointer-events: none; }
        .country span { display: block; padding: 14px 12px; border: 2px solid #e5e7eb; border-radius: 10px; text-align: center; font-weight: 600; cursor: pointer; transition: border-color .15s, background .15s; }
        .country span:hover { border-color: #f5d36b; }
        .country input:checked + span { border-color: #FFC200; background: #fff8e1; }
        .country input:focus-visible + span { outline: 2px solid #1f2937; outline-offset: 2px; }
        label.field { display: block; font-weight: 600; margin: 4px 0 6px; }
        select, input[type=text], input[type=number] { width: 100%; font: inherit; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 8px; background: #fff; margin-bottom: 12px; }
        select:disabled { background: #f9fafb; color: #9ca3af; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        @media (max-width: 480px) { .row { grid-template-columns: 1fr; } }
        button.secondary { margin-top: 0; background: #fff; border: 1px solid #d1d5db; font-weight: 500; }
        button.secondary:hover { background: #f9fafb; }
        button { width: 100%; margin-top: 20px; font: inherit; font-weight: 600; padding: 13px 16px; border: 0; border-radius: 10px; background: #FFC200; color: #1f2937; cursor: pointer; }
        button:hover { background: #f0b400; }
        .error { background: #fef2f2; color: #991b1b; border-radius: 8px; padding: 10px 12px; margin-bottom: 14px; }
        .icon { font-size: 2.5rem; line-height: 1; margin-bottom: 12px; }
        .row.find { grid-template-columns: 1fr auto; align-items: start; }
        .row.find button { width: auto; padding: 10px 14px; }
        .row button.secondary { margin-bottom: 8px; }
        #map { height: 320px; border-radius: 10px; border: 1px solid #d1d5db; margin-bottom: 12px; z-index: 0; }
        @media (max-width: 480px) { #map { height: 260px; } .row.find { grid-template-columns: 1fr; } .row.find button { width: 100%; } }
    </style>
    @stack('head')
</head>
<body>
<div class="wrap">
    <div class="brand">
        <img src="{{ asset('images/logo-hexa.png') }}" alt="">
        <span>{{ $charity }}</span>
    </div>
    <div class="card">
        @yield('content')
    </div>
</div>
</body>
</html>
