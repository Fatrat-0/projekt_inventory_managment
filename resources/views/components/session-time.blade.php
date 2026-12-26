@props(['value'])
@if($value)
    @php($time=\Illuminate\Support\Carbon::parse($value)->locale('hu'))
    <span class="block">{{ $time->diffInSeconds(now(),true)<60 ? 'Kevesebb mint egy perce' : $time->diffForHumans() }}</span>
    <time datetime="{{ $value }}" class="block text-xs font-normal text-gray-500">{{ \App\Support\SessionPresentation::dateTime($time) }}</time>
@else
    <span>Nem ismert</span>
@endif
