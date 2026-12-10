<section id="product-analysis-list" data-standard-list data-listing-page="product-analysis" :data-listing-view="viewMode" x-data="listingView('product-analysis-{{ $abc?'abc':'statistics' }}')" @resize.window="updateDefaultView(); closeMenus(true)" class="min-w-0 space-y-3">
    <header data-page-toolbar class="flex min-w-0 flex-wrap items-center justify-between gap-3"><div><h2 class="text-lg font-semibold">{{ $abc?'Részletes ABC-elemzés':'Részletes termékstatisztika' }}</h2><p data-listing-total class="text-xs text-gray-500">{{ $rows->total() }} találat</p></div><div class="flex gap-2"><x-listing-card-columns /><x-listing-view-toggle /></div></header>
    <p class="text-xs text-gray-500">Részletes listaszűrés: az alábbi beállítások {{ $abc?'nem számítják újra az ABC-besorolást':'nem módosítják a felső összesítőket és diagramokat' }}.</p>
    <form id="product-analysis-details" method="GET">
        @foreach(\Illuminate\Support\Arr::except($filters,['search','class','activity','per_page','sort_by','sort_dir','then_by','then_dir']) as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <x-listing-toolbar form="product-analysis-details" :$sorts :$filters>
            <x-slot:search><x-listing-search :endpoint="request()->url()" :query="$filters['search']" id="product-analysis-search" placeholder="Terméknév vagy cikkszám…" /></x-slot:search>
            @if($abc)<div><label for="abc-class" class="text-xs">ABC-osztály</label><select id="abc-class" name="class" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm"><option value="">Minden osztály</option>@foreach(['A','B','C','zero','unknown'] as $class)<option value="{{ $class }}" @selected($filters['class']===$class)>{{ ['zero'=>'Nulla értékű','unknown'=>'Nem besorolható'][$class] ?? $class }}</option>@endforeach</select></div>@endif
            <div><label for="analysis-activity" class="text-xs">Időszaki aktivitás <x-context-help concept="product_activity" /></label><select id="analysis-activity" name="activity" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm"><option value="all">Minden termék</option><option value="none" @selected($filters['activity']==='none')>Mozgás nélkül az időszakban</option></select></div>
        </x-listing-toolbar>
    </form>
    <div data-listing-table x-show="viewMode==='table'" class="relative min-w-0 overflow-x-auto rounded-lg border border-gray-200 bg-white"><table class="w-full text-left text-xs"><thead class="bg-gray-50"><tr>
        @foreach($columns as $key=>$label)
            <x-listing-sort-heading :field="['identity'=>'name','shares'=>'value','status'=>'movement_count'][$key]??$key" :$label :$sorts :$filters data-listing-column="{{ $key }}" x-show="columnVisible('{{ $key }}')" class="break-words px-2 py-3" />
        @endforeach
        <x-listing-column-heading />
    </tr></thead><tbody class="divide-y divide-gray-100">
        @foreach($rows as $item)<tr data-analysis-product="{{ $item['id'] }}">@foreach($columns as $field=>$label)<td data-listing-column="{{ $field }}" x-show="columnVisible('{{ $field }}')" @class(['break-words px-2 py-3 align-top','text-right tabular-nums'=>!in_array($field,['identity','category','class','status'],true)])>@include('products.analysis-field',['compactIdentity'=>true])</td>@endforeach<td></td></tr>@endforeach
    </tbody></table></div>
    <div data-listing-cards x-show="viewMode==='cards'" x-cloak class="grid min-w-0 gap-3" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,22rem),1fr))">
        @foreach($rows as $item)
        <article class="min-w-0 space-y-3 rounded-lg border border-gray-200 bg-white p-4">
            <header class="flex min-w-0 items-start justify-between gap-2"><div class="min-w-0"><div data-listing-column="identity">@include('products.analysis-field',['field'=>'identity','compactIdentity'=>true])</div><div data-listing-column="category" x-show="columnVisible('category')" class="mt-1 break-words text-xs text-gray-500">@include('products.analysis-field',['field'=>'category'])</div></div>
                @if($abc)<div data-listing-column="class" x-show="columnVisible('class')" class="shrink-0">@include('products.analysis-field',['field'=>'class'])</div>@endif
            </header>
            <div class="grid min-w-0 grid-cols-2 gap-3 border-t border-gray-100 pt-3">
                @foreach(array_intersect_key($columns,array_flip($abc?['quantity','price']:['quantity','available','external_in','external_out','price'])) as $field=>$label)
                    @include('products.analysis-card-field')
                @endforeach
            </div>
            @if(isset($columns['value']))@include('products.analysis-card-field',['field'=>'value','label'=>$columns['value'],'emphasized'=>true])@endif
            @if($abc)@include('products.analysis-card-field',['field'=>'shares','label'=>$columns['shares']])@else @include('products.analysis-card-field',['field'=>'status','label'=>$columns['status']])@endif
        </article>
        @endforeach
    </div>
    @if($rows->isEmpty())<p role="status" class="p-4 text-sm text-gray-600">Nincs a részletes szűrésnek megfelelő termék.</p>@endif
    <x-listing-footer :$rows form="product-analysis-details" select-id="analysis-per-page" :sizes="[10,25,50,100]" />
</section>
