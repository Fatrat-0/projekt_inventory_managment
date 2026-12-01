@php($depth = count($ancestors))
<div class="category-tree-entry flex min-w-0 items-start" style="--category-depth: {{ $filters['mode'] === 'tree' ? $depth : 0 }}">
    <span aria-hidden="true" data-tree-guide class="category-tree-guide shrink-0 self-stretch"></span>
    <span class="inline-flex w-6 shrink-0 justify-center">
        @if($filters['mode'] === 'tree' && $category->has_children)
            <button type="button" data-tree-main="{{ $category->getKey() }}" data-category-toggle="{{ $category->getKey() }}" @click="toggle({{ $category->getKey() }})" :aria-expanded="expanded.includes({{ $category->getKey() }})" aria-label="{{ $category->category_name }} alkategóriái" @keydown="treeKey($event, {{ $category->getKey() }}, {{ \Illuminate\Support\Js::from($ancestors) }}, true)" class="inline-flex h-6 w-6 items-center justify-center rounded text-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500"><span class="inline-flex transition-transform" :class="expanded.includes({{ $category->getKey() }}) ? 'rotate-0' : '-rotate-90'"><x-icon name="chevron-down" class="h-4 w-4" /></span></button>
        @elseif($filters['mode'] === 'tree' && $depth)<span aria-hidden="true" class="text-gray-400">↳</span>@endif
    </span>
    <div class="min-w-0 flex-1 [overflow-wrap:anywhere]">
        <a data-tree-label="{{ $category->getKey() }}" @unless($filters['mode'] === 'tree' && $category->has_children) data-tree-main="{{ $category->getKey() }}" @keydown="treeKey($event, {{ $category->getKey() }}, {{ \Illuminate\Support\Js::from($ancestors) }}, false)" @endunless href="{{ route('stock.index', array_filter(['category_id' => $category->getKey(), 'warehouse_id' => $filters['warehouse_id']])) }}" class="text-indigo-700 hover:underline {{ $category->has_children ? 'font-semibold' : 'font-medium' }}">{{ $category->category_name }}</a>
        <p class="mt-0.5 text-xs text-gray-500">#{{ $category->getKey() }}@if($filters['mode'] === 'flat' || $category->is_context || $depth > 6) · {{ $category->path }}@endif @if($depth > 6) · {{ $depth + 1 }}. szint @endif @if($category->is_context) · Hierarchikus környezet @endif</p>
        @include('categories.statistics-details')
    </div>
</div>
