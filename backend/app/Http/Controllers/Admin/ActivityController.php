<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function __invoke(Request $request): View
    {
        $logs = ActivityLog::with('user')
            ->when($request->string('action')->toString(), fn ($q, $a) => $q->where('action', $a))
            ->when($request->string('q')->toString(), fn ($q, $s) => $q->where('description', 'like', "%{$s}%"))
            ->latest('created_at')->latest('id')
            ->paginate(30)->withQueryString();
        $actions = ActivityLog::distinct()->orderBy('action')->pluck('action');

        return view('admin.activity', compact('logs', 'actions'));
    }
}
