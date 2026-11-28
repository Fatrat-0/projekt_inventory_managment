@props(['columns' => null])
<div data-listing-card-columns {{ $attributes->class('justify-end') }}>
    <x-listing-columns id="listing-card-columns" :$columns cards />
</div>
