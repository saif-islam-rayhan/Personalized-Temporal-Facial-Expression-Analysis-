<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\SystemHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __invoke(): View
    {
        $settings = [
            'repo_root' => config('ptfea.repo_root'),
            'python' => config('ptfea.python'),
            'analyze_script' => config('ptfea.analyze_script'),
            'timeout_seconds' => config('ptfea.timeout_seconds'),
            'real_sample_actor' => config('ptfea.real_sample_actor'),
        ];

        return view('admin.settings', [
            'settings' => $settings,
            'health' => SystemHealth::checks(),
            'res' => SystemHealth::resources(),
        ]);
    }

    public function profile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ]);
        $user->name = $data['name'];
        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }
        $user->save();
        ActivityLog::record('profile', ! empty($data['password']) ? 'Changed own password' : 'Updated profile', (string) $user->id);

        return back()->with('success', 'Profile saved.');
    }
}
