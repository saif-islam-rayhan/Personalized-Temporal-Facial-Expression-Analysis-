@php $icon = ['done' => 'check', 'failed' => 'alert', 'running' => 'clock', 'pending' => 'clock'][$status] ?? 'clock'; @endphp
<span class="st {{ $status }}"><x-icon :name="$icon"/>{{ ucfirst($status) }}</span>
