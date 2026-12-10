@php($columns=collect(\App\Support\ListingColumns::forRoute('users.access-overview'))->pluck('label','key')->all())
<section id="access-warehouse-list" data-standard-list data-listing-page="access-overview" x-data="listingView('access-overview')" :data-listing-view="viewMode" @resize.window="updateDefaultView(); closeMenus(true)" class="min-w-0 space-y-3">
    <header data-page-toolbar class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-lg font-semibold">Raktárankénti hozzáférések</h2><p data-listing-total class="text-xs text-gray-500">{{ $rows->total() }} találat</p></div><div class="flex gap-2"><x-listing-card-columns /><x-listing-view-toggle /></div></header>
    <p class="text-xs text-gray-600">A helyi létszám nem tartalmazza a globális adminisztrátorokat. A használható hozzáféréshez aktív fiók, beállított saját jelszó és megfelelő helyi szerepkör kell.</p>
    <p data-access-preferences x-cloak x-show="columnOptions.some(option => columnVisible(option.key) !== (option.defaultVisible ?? true))" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-600">Egyéni mezőbeállítások láthatók. <button type="button" @click="resetColumns()" class="min-h-11 rounded font-medium text-indigo-700 underline focus-visible:ring-2 focus-visible:ring-indigo-600">Kompakt alapnézet visszaállítása</button></p>
    <form id="access-details" method="GET"><input type="hidden" name="context" value="{{ $filters['context'] }}"><input type="hidden" name="accounts" value="{{ $filters['accounts'] }}">@if($filters['statistics'])<input type="hidden" name="statistics" value="1">@endif
        <x-listing-toolbar form="access-details" :sorts="\App\Http\Controllers\AccessOverviewController::SORTS" :$filters>
        <x-slot:search><x-listing-search :endpoint="request()->url()" :query="$filters['search']" id="access-warehouse-search" placeholder="Raktár neve…" /></x-slot:search>
        <div><label for="access-condition" class="text-xs">Hozzáférési állapot</label><select id="access-condition" name="condition" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm"><option value="">Minden állapot</option>@foreach(\App\Http\Controllers\AccessOverviewController::CONDITIONS as $key=>$label)<option value="{{ $key }}" @selected($filters['condition']===$key)>{{ $label }}</option>@endforeach</select></div>
        <div><label for="access-capability" class="text-xs">Használható helyi képesség</label><select id="access-capability" name="capability" class="mt-1 min-h-11 w-full min-w-0 rounded-md border-gray-300 text-sm"><option value="">Bármely képesség</option>@foreach(\App\Models\WarehouseMembership::CAPABILITIES as $key=>$cap)<option value="{{ $key }}" @selected($filters['capability']===$key)>{{ $cap['label'] }}</option>@endforeach</select></div>
        </x-listing-toolbar>
    </form>
    <div data-listing-table x-show="viewMode==='table'" class="relative min-w-0 overflow-x-auto rounded-lg border border-gray-200 bg-white">
        <table class="w-full text-left text-xs"><thead class="bg-gray-50"><tr>@foreach($columns as $key=>$label)<x-listing-sort-heading :field="$key" :$label :sorts="\App\Http\Controllers\AccessOverviewController::SORTS" :$filters data-listing-column="{{ $key }}" x-show="columnVisible('{{ $key }}')" class="px-3 py-3" />@endforeach<x-listing-column-heading /></tr></thead>
        @foreach($rows as $item)
            @php($detailId='access-table-details-'.$item['id'])
            <tbody x-data="accessWarehouse(@js(route('users.access-members',$item['id'])))" class="border-b border-gray-100">
                <tr data-access-warehouse="{{ $item['id'] }}">@foreach($columns as $field=>$label)<td data-listing-column="{{ $field }}" x-show="columnVisible('{{ $field }}')" class="break-words px-3 py-2 align-top">@include('users.access-field')</td>@endforeach<td></td></tr>
                <tr x-cloak x-show="expanded"><td :colspan="visibleColumnCount()+1" class="p-3"><div id="{{ $detailId }}">@include('users.access-expanded')</div></td></tr>
            </tbody>
        @endforeach
        </table>
    </div>
    <div data-listing-cards x-show="viewMode==='cards'" x-cloak class="grid min-w-0 gap-3" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,24rem),1fr))">
        @foreach($rows as $item)
            @php($detailId='access-card-details-'.$item['id'])
            <article data-access-card="{{ $item['id'] }}" x-data="accessWarehouse(@js(route('users.access-members',$item['id'])))" class="min-w-0 space-y-3 rounded-lg border border-gray-200 bg-white p-4">
                <header class="flex min-w-0 items-start justify-between gap-2"><div class="min-w-0 space-y-2"><div data-listing-column="name">@include('users.access-field',['field'=>'name'])</div><div data-listing-column="status">@include('users.access-field',['field'=>'status'])</div></div><div data-listing-column="details">@include('users.access-field',['field'=>'details'])</div></header>
                <dl class="grid min-w-0 grid-cols-2 gap-3">@foreach(\Illuminate\Support\Arr::except($columns,['name','status','details']) as $field=>$label)<div data-listing-column="{{ $field }}" x-show="columnVisible('{{ $field }}')" class="min-w-0 break-words {{ in_array($field,['permissions','members'])?'col-span-2':'' }}"><dt class="text-xs text-gray-500">{{ $label }}</dt><dd class="mt-1 text-sm tabular-nums">@include('users.access-field')</dd></div>@endforeach</dl>
                <div id="{{ $detailId }}" x-cloak x-show="expanded">@include('users.access-expanded')</div>
            </article>
        @endforeach
    </div>
    @if($rows->isEmpty())<p role="status" class="p-4 text-sm text-gray-600">Nincs a részletes szűrésnek megfelelő raktár.</p>@endif
    <x-listing-footer :$rows form="access-details" select-id="access-per-page" :sizes="[10,25,50,100]" />
</section>
