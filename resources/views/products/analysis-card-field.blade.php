<div data-listing-column="{{ $field }}" x-show="columnVisible('{{ $field }}')" @class(['min-w-0 break-words', 'rounded-md bg-gray-50 p-3'=>($emphasized??false)])>
    <p class="mb-1 text-xs text-gray-500">{{ $label }}</p>
    <div @class(['tabular-nums', 'text-xl font-semibold'=>($emphasized??false), 'text-sm'=>!($emphasized??false)])>@include('products.analysis-field')</div>
</div>
