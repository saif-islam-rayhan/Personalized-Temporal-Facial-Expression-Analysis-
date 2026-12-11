<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'PTFEA')</title>
    <meta name="description" content="Personalized Temporal Facial Expression Analysis — baseline-relative Transient, Persistent, Recurrent classification.">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/site.css') }}">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Ccircle cx='16' cy='16' r='14' fill='%2307131f' stroke='%232ec4b6' stroke-width='2'/%3E%3Cpath d='M6 20h6l3-9 4 13 3-7h4' fill='none' stroke='%23e7d7b8' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
</head>
<body>
<nav class="site-nav" id="nav">
    <a class="brand x-brand" href="{{ route('landing') }}"><span class="x-logo" aria-hidden="true"></span>PTFEA</a>
    <div class="nav-links">
        <a href="{{ route('landing') }}#how">How it works</a>
        <a href="{{ route('landing') }}#classes">Classes</a>
        <a href="{{ route('landing') }}#results">Results</a>
        <a href="{{ route('research') }}">Research</a>
        <a href="{{ route('analyze') }}">Analyze</a>
        @auth
            <a href="{{ route('admin.dashboard') }}">Admin</a>
        @else
            <a href="{{ route('login') }}">Admin</a>
        @endauth
        <a class="btn btn-primary" href="{{ route('analyze') }}">Run a clip</a>
    </div>
</nav>
@yield('content')
<footer class="site-footer">
    <div>
        <strong>PTFEA</strong>
        <div class="muted">Personalized Temporal Facial Expression Analysis</div>
    </div>
    <div class="footer-links">
        <a href="{{ route('research') }}">Paper companion</a>
        <a href="{{ route('analyze') }}">Demo</a>
        <a href="{{ route('login') }}">Admin</a>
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
