<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ str_replace('PTFEA', $brand['name'], $__env->yieldContent('title', $brand['name'])) }}</title>
    <meta name="description" content="{{ $brand['tagline'] ?: 'Baseline-relative Transient, Persistent, Recurrent classification of facial expressions.' }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/site.css') }}">
    <link rel="icon" href="{{ $brand['favicon'] }}">
</head>
<body>
<nav class="site-nav" id="nav">
    <a @class(['brand', 'x-brand', 'is-long' => $brand['long']]) href="{{ route('landing') }}" title="{{ $brand['name'] }}"><span @class(['x-logo', 'has-img' => $brand['logo']]) @if($brand['logo']) style="background-image:url('{{ $brand['logo'] }}')" @endif aria-hidden="true"></span><span class="x-brand-n">{{ $brand['name'] }}</span></a>
    <div class="nav-links">
        <a href="{{ route('landing') }}#how">How it works</a>
        <a href="{{ route('landing') }}#classes">Classes</a>
        <a href="{{ route('landing') }}#results">Results</a>
        <a href="{{ route('research') }}">Research</a>
        <a href="{{ route('analyze') }}">Analyze</a>
        @auth
            <a href="{{ route('admin.dashboard') }}">Admin</a>
        @else
            @if($brand['admin_link'])<a href="{{ route('login') }}">Admin</a>@endif
        @endauth
        <a class="btn btn-primary" href="{{ route('analyze') }}">Run a clip</a>
    </div>
</nav>
@yield('content')
<footer class="site-footer">
    <div>
        <strong>{{ $brand['name'] }}</strong>
        @if($brand['tagline'])<div class="muted">{{ $brand['tagline'] }}</div>@endif
        @if($brand['email'])<div class="muted"><a href="mailto:{{ $brand['email'] }}">{{ $brand['email'] }}</a></div>@endif
    </div>
    <div class="footer-links">
        <a href="{{ route('research') }}">Paper companion</a>
        <a href="{{ route('analyze') }}">Demo</a>
        @if($brand['admin_link'])<a href="{{ route('login') }}">Admin</a>@endif
    </div>
</footer>
<script>
  const nav = document.getElementById('nav');
  if (nav) {
    const onScroll = () => nav.classList.toggle('scrolled', window.scrollY > 12);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
  }
</script>
@stack('scripts')
</body>
</html>
