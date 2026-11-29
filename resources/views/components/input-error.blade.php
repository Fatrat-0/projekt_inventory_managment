@props(['messages'])

@if ($messages)
    <ul {{ $attributes->merge(['class' => 'min-w-0 text-sm text-red-700 space-y-1 [overflow-wrap:anywhere]']) }}>
        @foreach ((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
