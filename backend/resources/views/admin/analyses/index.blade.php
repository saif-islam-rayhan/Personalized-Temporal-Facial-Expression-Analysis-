@extends('layouts.admin')

@section('title', 'Analyses')
@section('heading', 'Analyses')
@section('crumbs')<a href="{{ route('admin.dashboard') }}">Dashboard</a> / Analyses @endsection

@php
    $q = request()->query();
    $sortLink = function (string $col, string $label) use ($q) {
        $cur = ($q['sort'] ?? 'created_at') === $col;
        $dir = $cur && ($q['dir'] ?? 'desc') === 'desc' ? 'asc' : 'desc';
        $arrow = $cur ? (($q['dir'] ?? 'desc') === 'desc' ? '↓' : '↑') : '';
        return '<a class="'.($cur ? 'on' : '').'" href="'.e(route('admin.analyses.index', array_merge($q, ['sort' => $col, 'dir' => $dir, 'page' => null]))).'">'.e($label).' '.$arrow.'</a>';
    };
    $tab = fn (array $p) => route('admin.analyses.index', array_merge(array_diff_key($q, array_flip(['status', 'starred', 'page'])), $p));
    $isTab = fn (string $k) => match ($k) { 'all' => empty($q['status']) && empty($q['starred']), 'starred' => ! empty($q['starred']), default => ($q['status'] ?? null) === $k && empty($q['starred']) };
@endphp

@section('actions')
    <a class="btn btn-soft btn-sm" href="{{ route('admin.analyses.export', $q) }}"><x-icon name="download" :size="16"/><span>Export CSV</span></a>
    <a class="btn btn-primary btn-sm" href="{{ route('admin.analyses.create') }}"><x-icon name="plus" :size="16"/><span>New analysis</span></a>
@endsection

@section('content')
<nav class="a-tabs" aria-label="Status">
    <a href="{{ $tab([]) }}" class="{{ $isTab('all') ? 'on' : '' }}">All<b>{{ $counts['all'] }}</b></a>
    <a href="{{ $tab(['status' => 'done']) }}" class="{{ $isTab('done') ? 'on' : '' }}">Completed<b>{{ $counts['done'] }}</b></a>
    <a href="{{ $tab(['status' => 'failed']) }}" class="{{ $isTab('failed') ? 'on' : '' }}">Failed<b>{{ $counts['failed'] }}</b></a>
    <a href="{{ $tab(['starred' => 1]) }}" class="{{ $isTab('starred') ? 'on' : '' }}">★ Starred<b>{{ $counts['starred'] }}</b></a>
</nav>

<section class="a-card">
    <form class="a-filters" method="GET" action="{{ route('admin.analyses.index') }}">
        @foreach(['status', 'starred', 'sort', 'dir'] as $keep)
            @if(!empty($q[$keep]))<input type="hidden" name="{{ $keep }}" value="{{ $q[$keep] }}">@endif
        @endforeach
        <input type="search" name="q" value="{{ $q['q'] ?? '' }}" placeholder="Search file name, UUID or notes" aria-label="Search">
        <select name="class" aria-label="Class">
            <option value="">All classes</option>
            @foreach(['Transient', 'Persistent', 'Recurrent', 'BaselineStable'] as $c)<option value="{{ $c }}" @selected(($q['class'] ?? '') === $c)>{{ $c }}</option>@endforeach
        </select>
        <select name="backend" aria-label="Feature backend">
            <option value="">Any backend</option>
            <option value="fer" @selected(($q['backend'] ?? '') === 'fer')>FER ResNet18</option>
            <option value="landmarks" @selected(($q['backend'] ?? '') === 'landmarks')>Landmarks</option>
        </select>
        <select name="source" aria-label="Source">
            <option value="">Any source</option>
            @foreach(['upload', 'sample', 'admin', 'camera', 'api'] as $s)<option value="{{ $s }}" @selected(($q['source'] ?? '') === $s)>{{ ucfirst($s) }}</option>@endforeach
        </select>
        <input type="date" name="from" value="{{ $q['from'] ?? '' }}" aria-label="From date">
        <input type="date" name="to" value="{{ $q['to'] ?? '' }}" aria-label="To date">
        <button class="btn btn-soft btn-sm" type="submit"><x-icon name="filter" :size="15"/> Filter</button>
        @if(collect($q)->except(['page', 'sort', 'dir'])->filter()->isNotEmpty())<a class="a-link" href="{{ route('admin.analyses.index') }}">Reset</a>@endif
    </form>

    <form method="POST" action="{{ route('admin.analyses.bulk') }}" id="bulkForm">
        @csrf
        <div class="a-bulk" id="bulkBar">
            <strong id="bulkN">0 selected</strong>
            <button class="btn btn-soft btn-sm" name="action" value="star" type="submit"><x-icon name="star" :size="15"/> Star</button>
            <button class="btn btn-soft btn-sm" name="action" value="unstar" type="submit">Unstar</button>
            <button class="btn btn-danger btn-sm" name="action" value="delete" type="submit" onclick="return confirm('Delete the selected analyses and their files?')"><x-icon name="trash" :size="15"/> Delete</button>
            <button class="btn btn-ghost btn-sm" type="button" id="bulkClear">Clear</button>
        </div>

        @if($analyses->isEmpty())
            <div class="a-empty"><x-icon name="search" :size="30"/><p>No analyses match these filters.</p></div>
        @else
        @php
            // hide columns that are empty on this page (older runs have no emotion layer / runtime)
            $hasSeq = $analyses->contains(fn ($r) => ! empty($r->result_json['emotion']['sequence'] ?? []));
            $hasRt = $analyses->contains(fn ($r) => $r->duration_ms);
        @endphp
        <div class="a-table-wrap">
            <table class="a-table a-list">
                <thead>
                <tr>
                    <th style="width:2.4rem"><input type="checkbox" id="selAll" aria-label="Select all on this page"></th>
                    <th style="width:2rem"></th>
                    <th>{!! $sortLink('original_filename', 'File') !!}</th>
                    <th>{!! $sortLink('clip_class', 'Class') !!}</th>
                    <th>{!! $sortLink('status', 'Status') !!}</th>
                    @if($hasSeq)<th>Emotion sequence</th>@endif
                    <th class="num">{!! $sortLink('segment_count', 'K') !!}</th>
                    @if($hasRt)<th class="num">{!! $sortLink('duration_ms', 'Runtime') !!}</th>@endif
                    <th>{!! $sortLink('created_at', 'Created') !!}</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach($analyses as $row)
                    @php $seq = $row->result_json['emotion']['sequence'] ?? []; @endphp
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="{{ $row->uuid }}" aria-label="Select {{ $row->original_filename }}"></td>
                        <td><button type="button" class="star-btn {{ $row->is_starred ? 'on' : '' }}" data-star="{{ route('admin.analyses.update', $row->uuid) }}" aria-label="Toggle star"><x-icon name="star" :size="16"/></button></td>
                        <td>
                            <a class="file" href="{{ route('admin.analyses.show', $row->uuid) }}" title="{{ $row->original_filename }}">{{ $row->original_filename }}</a>
                            <span class="sub">{{ Str::limit($row->uuid, 8, '') }} · <span class="tag">{{ $row->feature_backend ?? 'fer' }}</span> <span class="tag">{{ $row->source ?? 'upload' }}</span>@if($row->notes) <span class="tag" title="{{ $row->notes }}">note</span>@endif</span>
                        </td>
                        <td>@include('admin.partials.class-chip', ['class' => $row->clip_class])</td>
                        <td>@include('admin.partials.status', ['status' => $row->status])</td>
                        @if($hasSeq)<td class="muted" style="font-size:.8rem;max-width:14rem;">{{ $seq ? implode(' → ', $seq) : '—' }}</td>@endif
                        <td class="num">{{ $row->segment_count ?? '—' }}</td>
                        @if($hasRt)<td class="num muted">{{ $row->duration_ms ? number_format($row->duration_ms / 1000, 1).'s' : '—' }}</td>@endif
                        <td class="muted nowrap" title="{{ $row->created_at }}">{{ $row->created_at?->format('M j · H:i') }}</td>
                        <td>
                            <div class="row-actions">
                                <a href="{{ route('admin.analyses.show', $row->uuid) }}" title="Open"><x-icon name="chevron-right" :size="16"/></a>
                                <a href="{{ route('admin.analyses.compare', ['a' => $row->uuid]) }}" title="Compare"><x-icon name="compare" :size="16"/></a>
                                <a href="{{ route('admin.analyses.json', $row->uuid) }}" title="Download JSON"><x-icon name="download" :size="16"/></a>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </form>

    <div class="a-pager">
        <span>Showing {{ $analyses->firstItem() ?? 0 }}–{{ $analyses->lastItem() ?? 0 }} of {{ $analyses->total() }}</span>
        @if($analyses->hasPages())
            <nav aria-label="Pagination">
                <a class="{{ $analyses->onFirstPage() ? 'dis' : '' }}" href="{{ $analyses->previousPageUrl() }}" aria-label="Previous"><x-icon name="chevron-left" :size="15"/></a>
                @foreach($analyses->getUrlRange(max(1, $analyses->currentPage() - 2), min($analyses->lastPage(), $analyses->currentPage() + 2)) as $p => $url)
                    @if($p === $analyses->currentPage())<span class="cur">{{ $p }}</span>@else<a href="{{ $url }}">{{ $p }}</a>@endif
                @endforeach
                <a class="{{ $analyses->hasMorePages() ? '' : 'dis' }}" href="{{ $analyses->nextPageUrl() }}" aria-label="Next"><x-icon name="chevron-right" :size="15"/></a>
            </nav>
        @endif
    </div>
</section>
@endsection
