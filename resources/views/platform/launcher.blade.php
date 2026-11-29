{{-- The launcher (merge mockup, screen 2): one card per module the person may open. --}}
@php
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::before(trim((string) $user->name), ' ') ?: $user->name;
    $initials = collect(preg_split('/\s+/', trim((string) $user->name)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $logoutModule = $cards[0]['module'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Baitulmaal Programmes</title>
    <link rel="icon" href="{{ asset('images/logo-hexa.png') }}">
    <style>
        :root { --ink: #18181b; --muted: #71717a; --line: #e7e5e4; --gold: #FFC200; --gold-dark: #B38800; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: #f8f8f6; color: var(--ink); font: 15px/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .wrap { max-width: 1100px; margin: 0 auto; padding: 32px 24px 48px; display: grid; gap: 24px; }
        header { display: flex; justify-content: space-between; align-items: center; gap: 16px; }
        .date { color: var(--muted); font-size: 13px; margin: 0 0 2px; }
        h1 { margin: 0; font-size: 30px; letter-spacing: -.01em; }
        .who { display: flex; align-items: center; gap: 12px; }
        .avatar { width: 38px; height: 38px; border-radius: 999px; background: var(--ink); color: #fff; display: grid; place-items: center; font-weight: 700; font-size: 13px; }
        .logout { background: none; border: 1px solid var(--line); border-radius: 8px; padding: 7px 12px; color: var(--muted); cursor: pointer; font: inherit; font-size: 13px; }
        .logout:hover { color: #b91c1c; border-color: #fca5a5; }
        .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 16px; padding: 24px; display: grid; gap: 18px; align-content: start; }
        .card-head { display: flex; gap: 14px; align-items: center; }
        .badge { width: 46px; height: 46px; border-radius: 12px; display: grid; place-items: center; color: #fff; font-weight: 800; font-size: 12px; letter-spacing: .02em; }
        .badge-crs { background: var(--ink); }
        .badge-admin { background: #0c4a6e; }
        .card h2 { margin: 0; font-size: 19px; }
        .tagline { margin: 0; color: var(--muted); font-size: 13px; }
        .role { font-size: 13px; color: var(--muted); }
        .role b { color: var(--ink); font-weight: 600; }
        .figures { display: flex; gap: 28px; flex-wrap: wrap; }
        .figure strong { display: block; font-size: 26px; line-height: 1.1; }
        .figure span { color: var(--muted); font-size: 13px; }
        .open { justify-self: start; display: inline-flex; align-items: center; gap: 8px; background: var(--gold); color: var(--ink); text-decoration: none; font-weight: 600; padding: 10px 18px; border-radius: 10px; }
        .open:hover, .open:focus-visible { background: #E6AF00; outline: none; }
        .open:focus-visible { box-shadow: 0 0 0 3px var(--gold-dark); }
        .search { display: flex; gap: 8px; }
        .search input { flex: 1; border: 1px solid var(--line); border-radius: 10px; padding: 11px 14px; font: inherit; background: #fff; }
        .search input:focus { outline: none; border-color: var(--gold-dark); box-shadow: 0 0 0 3px #FFF18A; }
        .search button { border: 0; border-radius: 10px; padding: 0 18px; background: var(--ink); color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .hint { color: var(--muted); font-size: 12px; margin: 6px 2px 0; }
        .results { background: #fff; border: 1px solid var(--line); border-radius: 16px; padding: 18px 22px; display: grid; gap: 16px; }
        .results h3 { margin: 0 0 6px; font-size: 13px; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: .04em; }
        .results ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 2px; }
        .results a { display: flex; justify-content: space-between; gap: 16px; padding: 8px 10px; border-radius: 8px; color: inherit; text-decoration: none; }
        .results a:hover, .results a:focus-visible { background: #f5f5f4; outline: none; }
        .results small { color: var(--muted); }
        .results .activity { display: flex; justify-content: space-between; gap: 16px; padding: 8px 10px; border-radius: 8px; }
        .tag { display: inline-block; min-width: 38px; text-align: center; font-size: 10px; letter-spacing: .03em; color: #fff; border-radius: 5px; padding: 2px 5px; margin-right: 6px; }
        .tag-crs { background: var(--ink); }
        .tag-admin { background: #0c4a6e; }
    </style>
</head>
<body>
    <main class="wrap">
        <header>
            <div>
                <p class="date">{{ now()->format('l, j F') }}</p>
                <h1>{{ $greeting }}, {{ $firstName }}</h1>
            </div>
            <div class="who">
                <span class="avatar" aria-hidden="true">{{ $initials }}</span>
                <form method="POST" action="{{ route('filament.'.$logoutModule->value.'.auth.logout') }}">
                    @csrf
                    <button type="submit" class="logout">Sign out</button>
                </form>
            </div>
        </header>

        {{-- One search across both modules (merge mockup). Inside a module, Ctrl K does the same. --}}
        <form method="GET" action="{{ route('home') }}" role="search">
            <div class="search">
                <input type="search" name="q" value="{{ $query }}" placeholder="Search wells, gifts, programmes and partners" aria-label="Search both modules" autofocus>
                <button type="submit">Search</button>
            </div>
            <p class="hint">By code, title, village, donor or partner name. Inside a module, press Ctrl K.</p>
        </form>

        @if ($searched)
            <section class="results" aria-label="Search results">
                @forelse ($results as $group)
                    <div>
                        <h3>{{ $group['module']->badge() }} · {{ $group['label'] }}</h3>
                        <ul>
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
            </section>
        @endif

        <section class="cards" aria-label="Modules">
            @foreach ($cards as $card)
                @php $module = $card['module']; @endphp
                <article class="card">
                    <div class="card-head">
                        <span class="badge badge-{{ $module->value }}" aria-hidden="true">{{ $module->badge() }}</span>
                        <div>
                            <h2>{{ $module->label() }}</h2>
                            <p class="tagline">{{ $module->tagline() }}</p>
                        </div>
                    </div>

                    @if (filled($card['role']))
                        <div class="role">Your role: <b>{{ $card['role'] }}</b></div>
                    @endif

                    <div class="figures">
                        @foreach ($card['figures'] as $figure)
                            <div class="figure">
                                <strong>{{ number_format($figure['value']) }}</strong>
                                <span>{{ $figure['label'] }}</span>
                            </div>
                        @endforeach
                    </div>

                    <a class="open" href="{{ $module->url() }}">Open {{ $module->label() }} <span aria-hidden="true">&rarr;</span></a>
                </article>
            @endforeach
        </section>

        @if ($activity !== [])
            <section class="results" aria-label="Latest activity">
                <div>
                    <h3>Latest activity</h3>
                    <ul>
                        @foreach ($activity as $item)
                            <li>
                                <{{ $item['url'] ? 'a' : 'div' }} @if ($item['url']) href="{{ $item['url'] }}" @endif class="activity">
                                    <span><b class="tag tag-{{ $item['module']->value }}">{{ $item['module']->badge() }}</b> {{ $item['text'] }}</span>
                                    <small>{{ $item['by'] ? $item['by'].' · ' : '' }}<time datetime="{{ $item['at']->toIso8601String() }}" title="{{ $item['at']->format('j M Y, H:i') }}">{{ $item['at']->diffForHumans() }}</time></small>
                                </{{ $item['url'] ? 'a' : 'div' }}>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif
    </main>
</body>
</html>
