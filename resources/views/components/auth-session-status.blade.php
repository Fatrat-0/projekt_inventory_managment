@props(['status', 'type' => null])
@if($status)
    <x-alert :type="$type ?? session('status_type', 'info')" {{ $attributes }}>{{ $status }}</x-alert>
@endif
