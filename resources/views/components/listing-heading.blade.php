@props(['title', 'rows' => null, 'total' => null, 'description' => null, 'viewLabel' => 'Lista megjelenítése', 'columns' => null])
<header data-page-toolbar class="flex min-w-0 flex-wrap items-start justify-between gap-3">
    <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
        <h1 class="min-w-0 break-words text-xl font-semibold text-gray-900">{{ $title }}</h1>
        <span data-listing-total class="rounded-full border border-gray-200 bg-white px-2.5 py-1 text-xs tabular-nums text-gray-700">{{ $count ?? (($total ?? $rows->total()).' találat') }}</span>
        @if($description)<p class="w-full text-sm text-gray-600">{{ $description }}</p>@endif
    </div>
    <div class="flex min-w-0 flex-wrap items-center gap-2">
        {{ $slot }}
        <x-listing-card-columns :$columns />
        <x-listing-view-toggle :label="$viewLabel" />
    </div>
</header>
