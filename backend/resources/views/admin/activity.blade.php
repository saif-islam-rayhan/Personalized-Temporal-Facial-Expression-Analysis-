@extends('layouts.admin')

@section('title', 'Activity log')
@section('heading', 'Activity log')
@section('crumbs')<a href="{{ route('admin.dashboard') }}">Dashboard</a> / System @endsection

@section('content')
<section class="a-card">
    <form class="a-filters" method="GET">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search descriptions" aria-label="Search activity">
        <select name="action" aria-label="Action">
            <option value="">All actions</option>
            @foreach($actions as $a)<option value="{{ $a }}" @selected(request('action') === $a)>{{ str_replace('_', ' ', $a) }}</option>@endforeach
        </select>
        <button class="btn btn-soft btn-sm" type="submit"><x-icon name="filter" :size="15"/> Filter</button>
    </form>
    @if($logs->isEmpty())
        <div class="a-empty"><x-icon name="activity" :size="30"/><p>No activity recorded yet.</p></div>
    @else
        <div class="a-table-wrap">
            <table class="a-table">
                <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Description</th><th>IP</th></tr></thead>
                <tbody>
                @foreach($logs as $log)
                    <tr>
                        <td class="muted" title="{{ $log->created_at }}" style="white-space:nowrap">{{ $log->created_at?->format('M j, H:i:s') }}</td>
                        <td>{{ $log->user?->name ?? 'System' }}</td>
                        <td><span class="tag">{{ str_replace('_', ' ', $log->action) }}</span></td>
                        <td>
                            @if($log->subject && strlen($log->subject) > 20)
                                <a href="{{ route('admin.analyses.show', $log->subject) }}">{{ $log->description }}</a>
                            @else
                                {{ $log->description }}
                            @endif
                        </td>
                        <td class="sub">{{ $log->ip }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="a-pager"><span>{{ $logs->total() }} events</span>@if($logs->hasPages()){{ $logs->links('pagination.simple') }}@endif</div>
    @endif
</section>
@endsection
