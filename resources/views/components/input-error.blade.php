@props(['messages', 'type' => null])
@php([$feedbackIcon, $feedbackText, $feedbackLabel] = \App\Support\AuthFeedback::appearance($type ?? 'error'))

@if ($messages)
    <ul data-feedback-type="{{ \App\Support\AuthFeedback::type($type ?? 'error') }}" {{ $attributes->merge(['class' => 'min-w-0 text-sm space-y-1 [overflow-wrap:anywhere] '.$feedbackText]) }}>
        @foreach ((array) $messages as $message)
            <li>@if($type !== null)<x-icon :name="$feedbackIcon" class="mr-1 inline h-4 w-4" />@endif{{ $message }}</li>
        @endforeach
    </ul>
@endif
