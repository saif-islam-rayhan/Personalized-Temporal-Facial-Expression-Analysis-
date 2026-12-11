@extends('layouts.admin')

@section('title', 'Users')
@section('heading', 'Users')
@section('crumbs')<a href="{{ route('admin.dashboard') }}">Dashboard</a> / System @endsection

@section('actions')
    <button class="btn btn-primary btn-sm" type="button" onclick="document.getElementById('newUser').showModal()"><x-icon name="plus" :size="16"/><span>Add user</span></button>
@endsection

@section('content')
<section class="a-card">
    <form class="a-filters" method="GET">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name or email" aria-label="Search users">
        <button class="btn btn-soft btn-sm" type="submit"><x-icon name="search" :size="15"/> Search</button>
    </form>
    <div class="a-table-wrap">
        <table class="a-table">
            <thead><tr><th>User</th><th>Role</th><th class="num">Analyses</th><th>Last sign-in</th><th>Joined</th><th></th></tr></thead>
            <tbody>
            @foreach($users as $u)
                @php $ini = collect(explode(' ', $u->name ?: $u->email))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode(''); $me = $u->is(auth()->user()); @endphp
                <tr>
                    <td><div class="u-cell"><span class="u-av">{{ strtoupper($ini) }}</span><div><strong>{{ $u->name }}</strong>@if($me) <span class="tag">you</span>@endif<div class="sub">{{ $u->email }}</div></div></div></td>
                    <td>@if($u->is_admin)<span class="chip c-Recurrent">Admin</span>@else<span class="chip c-none">Viewer</span>@endif</td>
                    <td class="num">{{ $u->analyses_count }}</td>
                    <td class="muted">{{ $u->last_login_at?->diffForHumans() ?? 'never' }}</td>
                    <td class="muted">{{ $u->created_at?->format('M j, Y') }}</td>
                    <td>
                        <div class="row-actions">
                            <button type="button" title="Edit" onclick="document.getElementById('edit-{{ $u->id }}').showModal()"><x-icon name="edit" :size="16"/></button>
                            @unless($me)
                                <form method="POST" action="{{ route('admin.users.destroy', $u) }}" data-confirm="Delete {{ $u->email }}?">@csrf @method('DELETE')<button type="submit" title="Delete"><x-icon name="trash" :size="16"/></button></form>
                            @endunless
                        </div>
                        <dialog class="a-dialog" id="edit-{{ $u->id }}">
                            <h3>Edit {{ $u->name }}</h3>
                            <form method="POST" action="{{ route('admin.users.update', $u) }}">
                                @csrf @method('PATCH')
                                <div class="a-field"><label>Name</label><input name="name" value="{{ $u->name }}" required></div>
                                <div class="a-field"><label>Email</label><input type="email" name="email" value="{{ $u->email }}" required></div>
                                <div class="a-field"><label>New password</label><input type="password" name="password" autocomplete="new-password" placeholder="Leave blank to keep"><small>At least 8 characters.</small></div>
                                <input type="hidden" name="is_admin" value="0">
                                <label style="display:flex;gap:.5rem;align-items:center;"><input type="checkbox" name="is_admin" value="1" @checked($u->is_admin) @disabled($me)> Admin access</label>
                                @if($me)<input type="hidden" name="is_admin" value="1">@endif
                                <div class="a-dialog-f"><button class="btn btn-ghost btn-sm" type="button" onclick="this.closest('dialog').close()">Cancel</button><button class="btn btn-primary btn-sm" type="submit">Save</button></div>
                            </form>
                        </dialog>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="a-pager"><span>{{ $users->total() }} {{ Str::plural('user', $users->total()) }}</span>@if($users->hasPages()){{ $users->links('pagination.simple') }}@endif</div>
</section>

<dialog class="a-dialog" id="newUser">
    <h3>Add user</h3>
    <form method="POST" action="{{ route('admin.users.store') }}">
        @csrf
        <div class="a-field"><label>Name</label><input name="name" value="{{ old('name') }}" required></div>
        <div class="a-field"><label>Email</label><input type="email" name="email" value="{{ old('email') }}" required></div>
        <div class="a-field"><label>Password</label><input type="password" name="password" autocomplete="new-password" required><small>At least 8 characters.</small></div>
        <label style="display:flex;gap:.5rem;align-items:center;"><input type="checkbox" name="is_admin" value="1" checked> Admin access</label>
        <div class="a-dialog-f"><button class="btn btn-ghost btn-sm" type="button" onclick="this.closest('dialog').close()">Cancel</button><button class="btn btn-primary btn-sm" type="submit">Create</button></div>
    </form>
</dialog>
@endsection
