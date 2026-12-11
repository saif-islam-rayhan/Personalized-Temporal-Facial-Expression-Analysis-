<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') — {{ $brand['name'] }}</title>
    <link rel="icon" href="{{ $brand['favicon'] }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
    <script>if (localStorage.getItem('ptfea.sidebar') === 'mini') document.documentElement.classList.add('side-mini');</script>
</head>
<body class="a-body">
@php
    $nav = [
        'Overview' => [
            ['admin.dashboard', 'dashboard', 'Dashboard', 'admin.dashboard'],
        ],
        'Analyses' => [
            ['admin.analyses.index', 'analyses', 'All analyses', 'admin.analyses.index|admin.analyses.show'],
            ['admin.analyses.create', 'plus', 'New analysis', 'admin.analyses.create'],
            ['admin.live', 'camera', 'Live camera', 'admin.live'],
            ['admin.analyses.compare', 'compare', 'Compare', 'admin.analyses.compare'],
        ],
        'Research' => [
            ['admin.experiments', 'flask', 'Experiments', 'admin.experiments'],
        ],
        'System' => [
            ['admin.users.index', 'users', 'Users', 'admin.users.*'],
            ['admin.activity', 'activity', 'Activity log', 'admin.activity'],
            ['admin.settings', 'settings', 'Settings', 'admin.settings'],
        ],
    ];
    $me = auth()->user();
    $initials = collect(explode(' ', $me->name ?: $me->email))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
@endphp
<div class="a-shell">
    <aside class="a-side" id="side">
        <a class="a-brand" href="{{ route('admin.dashboard') }}">
            <span @class(['a-logo', 'has-img' => $brand['logo']]) @if($brand['logo']) style="background-image:url('{{ $brand['logo'] }}')" @endif aria-hidden="true"></span>
            <span @class(['a-brand-t', 'is-long' => $brand['long']]) title="{{ $brand['name'] }}"><span class="a-brand-n">{{ $brand['name'] }}</span><small>Admin</small></span>
        </a>
        <nav class="a-nav" aria-label="Admin">
            @foreach($nav as $group => $items)
                <p class="a-nav-h">{{ $group }}</p>
                @foreach($items as [$route, $icon, $label, $active])
                    @php $on = collect(explode('|', $active))->contains(fn ($p) => request()->routeIs($p)); @endphp
                    <a href="{{ route($route) }}" class="{{ $on ? 'on' : '' }}" title="{{ $label }}" @if($on) aria-current="page" @endif>
                        <x-icon :name="$icon"/><span>{{ $label }}</span>
                    </a>
                @endforeach
            @endforeach
            <p class="a-nav-h">Site</p>
            <a href="{{ route('landing') }}" title="View site"><x-icon name="globe"/><span>View site</span></a>
            <a href="{{ route('research') }}" title="Research page"><x-icon name="book"/><span>Research page</span></a>
        </nav>
        <div class="a-side-foot">
            <button type="button" class="a-collapse" id="collapse" aria-label="Collapse sidebar"><x-icon name="chevron-left"/><span>Collapse</span></button>
        </div>
    </aside>
    <div class="a-scrim" id="scrim"></div>

    <div class="a-main">
        <header class="a-top">
            <button type="button" class="a-icon-btn a-burger" id="burger" aria-label="Open menu"><x-icon name="menu"/></button>
            <div class="a-title">
                @hasSection('crumbs')<div class="a-crumbs">@yield('crumbs')</div>@endif
                <h1>@yield('heading', 'Dashboard')</h1>
            </div>
            <button type="button" class="a-search" id="openPalette"><x-icon name="search" :size="16"/><span>Search analyses…</span><kbd>Ctrl K</kbd></button>
            <div class="a-actions">@yield('actions')</div>
            <div class="a-user">
                <button type="button" class="a-avatar" id="userBtn" aria-haspopup="menu" aria-expanded="false">{{ strtoupper($initials) }}</button>
                <div class="a-menu" id="userMenu" role="menu">
                    <div class="a-menu-h"><strong>{{ $me->name }}</strong><span>{{ $me->email }}</span></div>
                    <a href="{{ route('admin.settings', 'account') }}" role="menuitem"><x-icon name="settings" :size="16"/> Profile &amp; password</a>
                    <a href="{{ route('admin.activity') }}" role="menuitem"><x-icon name="activity" :size="16"/> Activity log</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" role="menuitem"><x-icon name="logout" :size="16"/> Sign out</button></form>
                </div>
            </div>
        </header>

        <main class="a-content">
            @if($errors->any())
                <div class="a-alert err" role="alert"><x-icon name="alert"/><div>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>
            @endif
            @yield('content')
        </main>
    </div>
</div>

<div class="busy" id="busy" role="status" aria-live="polite"><div class="busy-in"><div class="spin"></div><strong id="busyMsg">Running the analysis pipeline…</strong><p>Face tracking, features, baseline and classification. This can take up to a minute.</p></div></div>

{{-- command palette --}}
<dialog class="a-palette" id="palette" aria-label="Search">
    <div class="a-pal-in"><x-icon name="search"/><input type="search" id="palQ" placeholder="Search analyses, or jump to a page…" autocomplete="off"></div>
    <ul id="palList" role="listbox"></ul>
    <p class="a-pal-foot"><kbd>↑</kbd><kbd>↓</kbd> move · <kbd>Enter</kbd> open · <kbd>Esc</kbd> close</p>
</dialog>

<div class="a-toasts" id="toasts" aria-live="polite">
    @if(session('success'))<div class="a-toast ok"><x-icon name="check"/><span>{{ session('success') }}</span></div>@endif
    @if(session('error'))<div class="a-toast err"><x-icon name="alert"/><span>{{ session('error') }}</span></div>@endif
</div>

<script>
    window.PTFEA = {
        searchUrl: @json(route('admin.analyses.search')),
        pages: @json(collect($nav)->flatten(1)->map(fn ($n) => ['title' => $n[2], 'url' => route($n[0])])->values()),
    };
</script>
<script src="{{ asset('js/admin.js') }}" defer></script>
<script type="module">
    import { mountAll } from '{{ asset('js/ptfea-scene.js') }}';
    mountAll();
</script>
@stack('scripts')
</body>
</html>
