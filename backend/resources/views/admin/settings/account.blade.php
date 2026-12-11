@php $u = auth()->user(); @endphp
<section class="a-card" id="profile">
    <div class="a-card-h"><div><h2>Profile</h2><p>Signed in as {{ $u->email }}{{ $u->is_admin ? ' · administrator' : '' }}</p></div></div>
    <form method="POST" action="{{ route('admin.settings.profile') }}" class="set-narrow">
        @csrf @method('PATCH')
        <div class="a-field"><label for="pname">Display name</label><input id="pname" name="name" value="{{ old('name', $u->name) }}" required maxlength="120"></div>
        <div class="a-field"><label>Email</label><input value="{{ $u->email }}" disabled><small>Another admin can change the email from <a class="a-link" href="{{ route('admin.users.index') }}">Users</a>.</small></div>

        <h3 class="set-sub"><x-icon name="lock" :size="16"/> Change password</h3>
        <div class="a-field"><label for="cur">Current password</label><input id="cur" type="password" name="current_password" autocomplete="current-password"><small>Needed only when you set a new password.</small></div>
        <div class="a-grid g-2">
            <div class="a-field"><label for="np">New password</label><input id="np" type="password" name="password" autocomplete="new-password" minlength="8"><small>At least 8 characters.</small></div>
            <div class="a-field"><label for="np2">Repeat new password</label><input id="np2" type="password" name="password_confirmation" autocomplete="new-password"></div>
        </div>
        <button class="btn btn-primary btn-sm" type="submit"><x-icon name="check" :size="15"/> Save profile</button>
    </form>
</section>

<section class="a-card">
    <div class="a-card-h"><div><h2>Active sessions</h2><p>{{ count($sessions) }} {{ \Illuminate\Support\Str::plural('browser', count($sessions)) }} signed in to your account. Sessions end after {{ config('session.lifetime') }} minutes without activity.</p></div></div>
    @if($sessions)
        <ul class="sess">
            @foreach(array_slice($sessions, 0, 6) as $s)
                <li @class(['cur' => $s['current']])>
                    <span class="sess-i"><x-icon :name="$s['mobile'] ? 'phone' : 'monitor'" :size="18"/></span>
                    <span class="sess-t"><b>{{ $s['device'] }}</b><small>{{ $s['ip'] ?: 'unknown IP' }} · {{ $s['current'] ? 'active now' : 'last active '.$s['last']->diffForHumans() }}</small></span>
                    @if($s['current'])<span class="tag best">This device</span>@endif
                </li>
            @endforeach
        </ul>
        @if(count($sessions) > 6)<p class="muted" style="font-size:.82rem;margin:-.4rem 0 1rem;">and {{ count($sessions) - 6 }} older {{ \Illuminate\Support\Str::plural('session', count($sessions) - 6) }}.</p>@endif
    @else
        <p class="muted">Session tracking needs the database session driver.</p>
    @endif

    <form method="POST" action="{{ route('admin.settings.sessions.logout') }}" class="sess-out">
        @csrf
        <div class="a-field" style="margin:0;flex:1;max-width:320px;"><label for="lop">Confirm with your password</label><input id="lop" type="password" name="password" required autocomplete="current-password"></div>
        <button class="btn btn-soft btn-sm" type="submit" @disabled(count($sessions) < 2 && $sessions)><x-icon name="logout" :size="15"/> Sign out other sessions</button>
    </form>
</section>
