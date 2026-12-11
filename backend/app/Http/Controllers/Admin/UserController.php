<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::query()
            ->withCount('analyses')
            ->when($request->string('q')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->orderByDesc('is_admin')->orderBy('name')
            ->paginate(20)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', Password::min(8)],
            'is_admin' => ['nullable', 'boolean'],
        ]);
        $user = User::create([...$data, 'is_admin' => (bool) ($data['is_admin'] ?? false)]);
        ActivityLog::record('user_create', 'Created user '.$user->email, (string) $user->id);

        return back()->with('success', 'User '.$user->email.' created.');
    }

    public function update(User $user, Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', Password::min(8)],
            'is_admin' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('is_admin', $data) && ! $data['is_admin'] && $user->is($request->user())) {
            return back()->with('error', 'You cannot remove your own admin access.');
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);
        ActivityLog::record('user_update', 'Updated user '.$user->email, (string) $user->id);

        return back()->with('success', 'User '.$user->email.' updated.');
    }

    public function destroy(User $user, Request $request): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot delete your own account.');
        }
        if ($user->is_admin && User::where('is_admin', true)->count() <= 1) {
            return back()->with('error', 'At least one admin must remain.');
        }
        $email = $user->email;
        $user->delete();
        ActivityLog::record('user_delete', 'Deleted user '.$email);

        return back()->with('success', 'User '.$email.' deleted.');
    }
}
