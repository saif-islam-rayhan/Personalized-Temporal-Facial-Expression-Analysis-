<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin login — {{ $brand['name'] }}</title>
    <link rel="icon" href="{{ $brand['favicon'] }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/site.css') }}">
</head>
<body>
<main class="l-wrap">
    <section class="l-art" aria-label="Animated face tracked against its personal baseline">
        <div class="login-scene" data-ptfea-scene data-layout="portrait"></div>
        <div class="l-art-copy">
            <a @class(['brand', 'x-brand', 'is-long' => $brand['long']]) href="{{ route('landing') }}" title="{{ $brand['name'] }}"><span @class(['x-logo', 'has-img' => $brand['logo']]) @if($brand['logo']) style="background-image:url('{{ $brand['logo'] }}')" @endif aria-hidden="true"></span><span class="x-brand-n">{{ $brand['name'] }}</span></a>
            <h2>Every face measured against its own normal.</h2>
            <p>Track runs, compare results and manage the analysis engine from one place.</p>
        </div>
    </section>

    <section class="l-form">
        <div class="l-card">
            <h1>Welcome back</h1>
            <p class="sub">Sign in to the {{ $brand['name'] }} admin panel.</p>

            @if($errors->any())
                <div class="flash err" role="alert">
                    @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('login.store') }}" id="loginForm">
                @csrf
                <div class="l-field">
                    <label for="email">Email</label>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18v12H3zM3 7l9 6 9-6"/></svg>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                </div>
                <div class="l-field">
                    <label for="password">Password</label>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 11h12v9H6zM8 11V8a4 4 0 0 1 8 0v3"/></svg>
                    <input id="password" type="password" name="password" autocomplete="current-password" required>
                    <button type="button" class="l-eye" id="togglePw" aria-label="Show password">Show</button>
                </div>
                <div class="l-row">
                    <label><input type="checkbox" name="remember" value="1"> Remember me</label>
                </div>
                <button class="btn btn-primary l-submit" type="submit">Sign in</button>
            </form>

            @if(app()->environment('local'))
                <p class="l-hint">Local default: <code>admin@ptfea.local</code> / <code>password</code></p>
            @endif
            <a class="l-back" href="{{ route('landing') }}">← Back to site</a>
        </div>
    </section>
</main>
<script type="module">
    import { mountAll } from '{{ asset('js/ptfea-scene.js') }}';
    mountAll();
</script>
<script>
    const pw = document.getElementById('password'), eye = document.getElementById('togglePw');
    eye.addEventListener('click', () => { const show = pw.type === 'password'; pw.type = show ? 'text' : 'password'; eye.textContent = show ? 'Hide' : 'Show'; eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password'); });
    document.getElementById('loginForm').addEventListener('submit', (e) => { const b = e.target.querySelector('.l-submit'); b.disabled = true; b.textContent = 'Signing in…'; });
</script>
</body>
</html>
