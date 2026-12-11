@extends('layouts.admin')

@section('title', 'Settings · '.$tabs[$tab][0])
@section('heading', 'Settings')
@section('crumbs')<a href="{{ route('admin.dashboard') }}">Dashboard</a> / <a href="{{ route('admin.settings') }}">Settings</a> / {{ $tabs[$tab][0] }}@endsection

@section('content')
<div class="set-wrap">
    <nav class="set-nav a-card" aria-label="Settings sections">
        @foreach($tabs as $key => [$label, $icon, $hint])
            <a href="{{ route('admin.settings', $key) }}" @class(['on' => $tab === $key]) @if($tab === $key) aria-current="page" @endif>
                <x-icon :name="$icon" :size="18"/>
                <span><b>{{ $label }}</b><small>{{ $hint }}</small></span>
            </a>
        @endforeach
    </nav>

    <div class="set-body">
        @include('admin.settings.'.$tab)
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/settings.js') }}" defer></script>
@endpush
