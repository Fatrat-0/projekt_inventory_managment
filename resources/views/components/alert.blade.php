@props(['type' => 'info'])
@php
    $type = \App\Support\AuthFeedback::type($type);
    [$icon, $textClass, $label] = \App\Support\AuthFeedback::appearance($type);
    // Keep literal classes in the scanned Blade source for clean production builds.
    $classes = match ($type) {
        'success' => 'border-green-200 bg-green-50 text-green-800',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-900',
        'error' => 'border-red-200 bg-red-50 text-red-800',
        default => 'border-blue-200 bg-blue-50 text-blue-900',
    };
@endphp
<div data-feedback-type="{{ $type }}" role="{{ $type === 'error' ? 'alert' : 'status' }}" {{ $attributes->merge(['class' => 'flex min-w-0 items-start gap-2 rounded-md border p-3 text-sm [overflow-wrap:anywhere] '.$classes]) }}>
    <x-icon :name="$icon" class="mt-0.5 h-5 w-5 shrink-0" /><div class="min-w-0">{{ $slot }}</div>
</div>
