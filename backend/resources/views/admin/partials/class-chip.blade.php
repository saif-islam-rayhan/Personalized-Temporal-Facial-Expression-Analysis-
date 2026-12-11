@php $head = $class ? explode('/', $class)[0] : null; @endphp
@if($head)<span class="chip c-{{ $head }}" title="{{ $class }}">{{ $head }}</span>@else<span class="chip c-none">—</span>@endif
