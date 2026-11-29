@props(['columns' => null, 'actions' => false])
<th scope="col" data-listing-column-heading @if($actions) data-listing-column="actions" @else x-cloak @endif
    class="sticky right-0 z-10 w-12 bg-gray-50 px-1 text-right">
    @if($actions)<span class="sr-only">Műveletek</span>@endif
    <x-listing-columns id="listing-table-columns" :$columns />
</th>
