{{--
    The launcher (merge mockup, screen 2): one card per module the person may
    open. Redrawn on 4 December 2026, when the client asked for an entry to
    the two systems that looks professional: the Baitulmaal logo and a field
    photo up top, the two systems side by side as the main choice, and the
    search and latest activity below them.
--}}
@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::before(trim((string) $user->name), ' ') ?: $user->name;
    $initials = collect(preg_split('/\s+/', trim((string) $user->name)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $logoutModule = $cards[0]['module'];
    // What each system is for, in a line, under its name.
    $about = [
        'crs' => 'Programmes in every sector and country: proposals, approvals, partners, budgets and reporting.',
        'admin' => 'Each water well from donation to inauguration: countries, partners, contracts, engineering and payments.',
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Baitulmaal Programmes</title>
    <link rel="icon" href="{{ asset('images/logo-hexa.png') }}">
    <style>
        :root { --ink: #18181b; --ink-2: #27272a; --muted: #6b6b73; --line: #e7e5e0; --bg: #f6f5f2; --gold: #FFC200; --gold-dark: #B38800; --sea: #0c4a6e; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: var(--bg); color: var(--ink); font: 15px/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; -webkit-font-smoothing: antialiased; }
        a { color: inherit; }
        .container { max-width: 1160px; margin: 0 auto; padding: 0 28px; }

        /* Top bar: the logo and the platform's name, the person on the right. */
        .topbar { background: #fff; border-bottom: 1px solid var(--line); }
        .topbar .container { height: 76px; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
        .brand { display: flex; align-items: center; gap: 14px; text-decoration: none; }
        .brand img { height: 58px; width: auto; margin: 0 -6px; } /* the image has a white margin */
        .brand-name { padding-left: 14px; border-left: 1px solid var(--line); line-height: 1.2; }
        .brand-name b { display: block; font-size: 15px; }
        .brand-name span { font-size: 12px; color: var(--muted); }
        .who { display: flex; align-items: center; gap: 12px; }
        .who-text { text-align: right; line-height: 1.25; }
        .who-text b { display: block; font-size: 14px; font-weight: 600; }
        .who-text span { font-size: 12px; color: var(--muted); }
        .avatar { width: 38px; height: 38px; border-radius: 999px; background: var(--ink); color: var(--gold); display: grid; place-items: center; font-weight: 700; font-size: 13px; }
        .logout { background: none; border: 1px solid var(--line); border-radius: 8px; padding: 7px 12px; color: var(--muted); cursor: pointer; font: inherit; font-size: 13px; }
        .logout:hover { color: #b91c1c; border-color: #fca5a5; }

        /* The banner: a field photo under a dark wash, the greeting on it. */
        .hero { position: relative; color: #fff; background: var(--ink) url('{{ asset('images/launcher-hero.jpg') }}') center 35% / cover no-repeat; }
        .hero::before { content: ""; position: absolute; inset: 0; background: linear-gradient(90deg, rgba(24,24,27,.94) 0%, rgba(24,24,27,.82) 45%, rgba(24,24,27,.45) 100%); }
        .hero .container { position: relative; padding-top: 44px; padding-bottom: 112px; }
        .eyebrow { display: inline-flex; align-items: center; gap: 8px; margin: 0 0 10px; font-size: 12px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--gold); }
        .eyebrow::before { content: ""; width: 18px; height: 2px; background: var(--gold); }
        .hero h1 { margin: 0; font-size: 34px; line-height: 1.15; letter-spacing: -.015em; }
        .hero p.lead { margin: 10px 0 0; max-width: 560px; color: #d4d4d8; font-size: 15px; }

        /* The two systems: the main choice on the page, over the banner's edge. */
        .modules { margin-top: -80px; position: relative; display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 24px; }
        .card { position: relative; background: #fff; border: 1px solid var(--line); border-radius: 18px; padding: 28px; display: flex; flex-direction: column; gap: 20px; box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 12px 32px -12px rgba(0,0,0,.18); transition: transform .18s ease, box-shadow .18s ease; overflow: hidden; }
        .card::before { content: ""; position: absolute; inset: 0 0 auto 0; height: 4px; background: var(--accent); }
        .card:hover { transform: translateY(-3px); box-shadow: 0 1px 2px rgba(0,0,0,.04), 0 20px 40px -14px rgba(0,0,0,.25); }
        .card-crs { --accent: var(--gold); --tile: var(--ink); --tile-ink: var(--gold); }
        .card-admin { --accent: #0ea5e9; --tile: var(--sea); --tile-ink: #fff; }
        .card-head { display: flex; gap: 16px; align-items: flex-start; }
        .tile { flex: none; width: 54px; height: 54px; border-radius: 14px; display: grid; place-items: center; background: var(--tile); color: var(--tile-ink); }
        .tile svg { width: 28px; height: 28px; }
        .card h2 { margin: 2px 0 2px; font-size: 21px; letter-spacing: -.01em; }
        .tagline { margin: 0; color: var(--muted); font-size: 13px; }
        .about { margin: 0; color: #3f3f46; font-size: 14px; }
        .figures { display: grid; border: 1px solid var(--line); border-radius: 12px; background: #fafaf8; }
        .figure { padding: 14px 16px; }
        .figure + .figure { border-left: 1px solid var(--line); }
        .figure strong { display: block; font-size: 24px; line-height: 1.1; letter-spacing: -.01em; font-variant-numeric: tabular-nums; }
        .figure span { color: var(--muted); font-size: 12px; text-transform: capitalize; }
        .card-foot { margin-top: auto; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
        .role { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: var(--muted); background: #f4f4f2; border-radius: 999px; padding: 5px 11px; }
        .role b { color: var(--ink); font-weight: 600; }
        .open { display: inline-flex; align-items: center; gap: 10px; background: var(--gold); color: var(--ink); text-decoration: none; font-weight: 700; font-size: 14px; padding: 12px 20px; border-radius: 10px; transition: background-color .15s, gap .15s; }
        .open:hover, .open:focus-visible { background: #E6AF00; gap: 14px; outline: none; }
        .open:focus-visible { box-shadow: 0 0 0 3px var(--gold-dark); }

        /* Search and activity, below the choice. */
        .lower { display: grid; gap: 24px; margin: 32px auto 0; }
        .panel { background: #fff; border: 1px solid var(--line); border-radius: 16px; padding: 20px 24px; }
        .panel-title { margin: 0 0 12px; font-size: 12px; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: .06em; }
        .search { display: flex; gap: 8px; }
        .search-field { position: relative; flex: 1; }
        .search-field svg { position: absolute; left: 14px; top: 50%; width: 18px; height: 18px; transform: translateY(-50%); color: var(--muted); }
        .search input { width: 100%; border: 1px solid var(--line); border-radius: 10px; padding: 12px 14px 12px 42px; font: inherit; background: #fafaf8; }
        .search input:focus { outline: none; background: #fff; border-color: var(--gold-dark); box-shadow: 0 0 0 3px #FFF18A; }
        .search button { border: 0; border-radius: 10px; padding: 0 22px; background: var(--ink); color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .search button:hover { background: var(--ink-2); }
        .hint { color: var(--muted); font-size: 12px; margin: 8px 2px 0; }
        kbd { font: 11px ui-monospace, SFMono-Regular, Menlo, monospace; border: 1px solid var(--line); border-bottom-width: 2px; border-radius: 4px; padding: 0 4px; background: #fff; }
        .results { display: grid; gap: 16px; margin-top: 16px; }
        .list { list-style: none; margin: 0; padding: 0; display: grid; }
        .list a, .list .row { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 10px; border-radius: 8px; text-decoration: none; }
        .list li + li { border-top: 1px solid #f1f0ec; }
        .list a:hover, .list a:focus-visible { background: #f7f6f2; outline: none; }
        .list small { color: var(--muted); white-space: nowrap; }
        .tag { display: inline-block; min-width: 40px; text-align: center; font-size: 10px; font-weight: 700; letter-spacing: .04em; border-radius: 5px; padding: 2px 6px; margin-right: 8px; }
        .tag-crs { background: var(--ink); color: var(--gold); }
        .tag-admin { background: var(--sea); color: #fff; }

        footer { color: var(--muted); font-size: 12px; text-align: center; padding: 32px 0 40px; }

        @media (max-width: 720px) {
            .container { padding: 0 18px; }
            .brand-name, .who-text { display: none; }
            .hero h1 { font-size: 26px; }
            .modules { grid-template-columns: 1fr; }
            .list a, .list .row { flex-direction: column; align-items: flex-start; gap: 2px; }
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="container">
            <a class="brand" href="{{ route('home') }}">
                <img src="{{ asset('images/brand-logo.png') }}" alt="Baitulmaal">
                <span class="brand-name"><b>Programmes Platform</b><span>Water Wells · CRS</span></span>
            </a>
            <div class="who">
                <span class="who-text"><b>{{ $user->name }}</b><span>{{ $user->email }}</span></span>
                <span class="avatar" aria-hidden="true">{{ $initials }}</span>
                <form method="POST" action="{{ route('filament.'.$logoutModule->value.'.auth.logout') }}">
                    @csrf
                    <button type="submit" class="logout">Sign out</button>
                </form>
            </div>
        </div>
    </header>

    <section class="hero">
        <div class="container">
            <p class="eyebrow">{{ now()->format('l, j F Y') }}</p>
            <h1>{{ $greeting }}, {{ $firstName }}</h1>
            <p class="lead">Choose the system you want to work in. You can move between them at any time from the switch beside the logo.</p>
        </div>
    </section>

    <main class="container">
        <section class="modules" aria-label="Systems">
            @foreach ($cards as $card)
                @php $module = $card['module']; @endphp
                <article class="card card-{{ $module->value }}">
                    <div class="card-head">
                        <span class="tile" aria-hidden="true">
                            @if ($module === \App\Platform\Module::Wells)
                                {{-- A water drop. --}}
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2.7S5.5 9.6 5.5 14.5a6.5 6.5 0 0 0 13 0C18.5 9.6 12 2.7 12 2.7Z"/><path d="M9 15a3 3 0 0 0 3 3"/></svg>
                            @else
                                {{-- A globe: programmes in every country. --}}
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18a14 14 0 0 1 0-18Z"/></svg>
                            @endif
                        </span>
                        <div>
                            <h2>{{ $module->label() }}</h2>
                            <p class="tagline">{{ $module->tagline() }}</p>
                        </div>
                    </div>

                    <p class="about">{{ $about[$module->value] ?? '' }}</p>

                    <div class="figures" style="grid-template-columns: repeat({{ max(1, count($card['figures'])) }}, 1fr)">
                        @foreach ($card['figures'] as $figure)
                            <div class="figure">
                                <strong>{{ number_format($figure['value']) }}</strong>
                                <span>{{ $figure['label'] }}</span>
                            </div>
                        @endforeach
                    </div>

                    <div class="card-foot">
                        @if (filled($card['role']))
                            <span class="role">Your role: <b>{{ $card['role'] }}</b></span>
                        @else
                            <span></span>
                        @endif
                        <a class="open" href="{{ $module->url() }}">Open {{ $module->shortLabel() }} <span aria-hidden="true">&rarr;</span></a>
                    </div>
                </article>
            @endforeach
        </section>

        <div class="lower">
            {{-- One search across both modules (merge mockup). Inside a module, Ctrl K does the same. --}}
            <section class="panel">
                <h2 class="panel-title">Search both systems</h2>
                <form method="GET" action="{{ route('home') }}" role="search">
                    <div class="search">
                        <div class="search-field">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                            <input type="search" name="q" value="{{ $query }}" placeholder="Search wells, gifts, programmes and partners" aria-label="Search both modules" @if ($searched) autofocus @endif>
                        </div>
                        <button type="submit">Search</button>
                    </div>
                    <p class="hint">By code, title, village, donor or partner name. Inside a system, press <kbd>Ctrl</kbd> <kbd>K</kbd>.</p>
                </form>

                @if ($searched)
                    <div class="results" aria-label="Search results">
                        @forelse ($results as $group)
                            <div>
                                <h3 class="panel-title">{{ $group['module']->badge() }} · {{ $group['label'] }}</h3>
                                <ul class="list">
                                    @foreach ($group['results'] as $hit)
                                        <li>
                                            <a href="{{ $hit['url'] }}">
                                                <span>{{ $hit['title'] }}</span>
                                                <small>{{ collect($hit['details'])->map(fn ($value, $label) => $label.': '.$value)->implode(' · ') }}</small>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @empty
                            <p class="hint">Nothing found for “{{ $query }}”.</p>
                        @endforelse
                    </div>
                @endif
            </section>

            @if ($activity !== [])
                <section class="panel" aria-label="Latest activity">
                    <h2 class="panel-title">Latest activity</h2>
                    <ul class="list">
                        @foreach ($activity as $item)
                            <li>
                                <{{ $item['url'] ? 'a' : 'div' }} @if ($item['url']) href="{{ $item['url'] }}" @endif class="row">
                                    <span><b class="tag tag-{{ $item['module']->value }}">{{ $item['module']->badge() }}</b>{{ $item['text'] }}</span>
                                    <small>{{ $item['by'] ? $item['by'].' · ' : '' }}<time datetime="{{ $item['at']->toIso8601String() }}" title="{{ $item['at']->format('j M Y, H:i') }}">{{ $item['at']->diffForHumans() }}</time></small>
                                </{{ $item['url'] ? 'a' : 'div' }}>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </main>

    <footer>Baitulmaal · Programmes Platform · {{ now()->year }}</footer>
</body>
</html>
