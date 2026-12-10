@php($unknown=$row->available===null)
@php($low=!$unknown && $row->minimum!==null && $row->available<$row->minimum)
@switch($field)
@case('product')
    <a href="{{ route('products.show',$row->product_id) }}" class="font-semibold text-indigo-700 hover:underline">{{ $row->product_name }}</a><p class="mt-1 break-all font-mono text-xs text-gray-500">{{ $row->sku }}</p><p class="mt-1 text-xs text-gray-500">{{ $row->category_name ?? 'Kategória nélkül' }}</p>
    <p data-shortage-state class="mt-2 text-xs font-semibold {{ $unknown?'text-amber-900':($low || $row->physical==0?'text-red-700':'text-gray-700') }}">{{ $unknown?'Nem állapítható meg':($low?($row->physical==0?'Kifogyott · minimum alatt':'Minimum alatt'):($row->physical==0?'Kifogyott fizikai készlet':($row->available==0?'Van áru, nem kitárolható':($row->minimum===null?'Nincs minimum':'Minimumot eléri')))) }}</p>
@break
@case('warehouse'){{ $row->warehouse_name }}@break
@case('stock')
    <p>Kitárolható: <strong class="tabular-nums">{{ \App\Support\StockQuantity::format($row->available===null?null:(int)$row->available) }}</strong></p><p class="mt-1">Minimum: <strong>{{ $row->minimum===null?'Nincs beállítva':\App\Support\StockQuantity::format((int)$row->minimum) }}</strong></p><p class="mt-1 text-xs text-gray-500">Fizikai: {{ \App\Support\StockQuantity::format((int)$row->physical) }} · {{ $row->minimum_source }}</p>
@break
@case('problem')
    <p data-shortage-quantity class="font-semibold tabular-nums {{ $unknown?'text-amber-900':($low?'text-red-700':'text-gray-700') }}">{{ $unknown?'Nem állapítható meg':($row->minimum===null?'Nincs beállított minimum':\App\Support\StockQuantity::format((int)$row->shortage)) }}</p>
    @if(!$unknown && $row->minimum!==null && $row->minimum>0)<p class="mt-1 text-xs">Minimumteljesülés: {{ \App\Support\StatisticsPresentation::percentage($row->available,$row->minimum) }}</p>@elseif($row->minimum!==null && $row->minimum==0)<p class="mt-1 text-xs">Beállított nulla minimum</p>@endif
@break
@case('progress')
    @if($filters['mode']==='local' && $scope->canInspect((int)$row->warehouse_id))<a data-replenishment-direct href="{{ route('stock.replenishment',['stock'=>$row->id,'context'=>$context]) }}" class="inline-flex min-h-11 items-center text-xs font-semibold text-indigo-700 underline">Utánpótlási lehetőségek</a>@endif
    @if($filters['mode']==='global')<span class="text-xs text-gray-500">Raktáranként vizsgálható</span>
    @elseif($row->incoming===null)<span class="text-xs text-gray-500">Részletes utánpótlási hozzáférés szükséges</span>
    @else<p class="text-xs">Úton lévő utánpótlás: <strong>{{ \App\Support\StockQuantity::format((int)$row->incoming) }}</strong></p><p class="mt-1 text-xs">Jóváhagyásra váró vagy előkészítés alatt álló igény: {{ \App\Support\StockQuantity::format((int)$row->planned) }} · {{ $row->intent_count }} igény</p>
        @if($row->intent_count>0)<p class="mt-1 text-xs text-amber-900">Folyamatban lévő igény; a jóváhagyás és teljesítés még ellenőrizendő.</p>@endif
        @if($low && $row->incoming < $row->shortage)<p class="mt-1 text-xs text-red-700">További utánpótlásra lehet szükség.</p>@endif
        @if($low && $row->incoming >= $row->shortage)<p class="mt-1 text-xs font-medium text-indigo-700">Az úton lévő áru fedezheti a hiányt; átvétel és betárolás még szükséges.</p>@endif
    @endif
@break
@case('actions')
    @php($menuId='shortage-actions-'.$filters['mode'].'-'.$row->id.'-'.($variant ?? 'table'))
    <div x-data="rowActions" class="flex shrink-0 justify-end" @resize.window="if(open) position()" @scroll.window.capture="if(open) position()">
        <button type="button" x-ref="trigger" popovertarget="{{ $menuId }}" aria-controls="{{ $menuId }}" aria-haspopup="menu" :aria-expanded="open" aria-label="Műveletek: {{ $row->product_name }} · {{ $row->warehouse_name }}" @keydown.arrow-down.prevent="keyboardOpen()" @keydown.arrow-up.prevent="keyboardOpen(true)" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-md text-xl font-semibold text-gray-500 hover:bg-indigo-50 hover:text-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500"><span aria-hidden="true">⋮</span></button>
        <div id="{{ $menuId }}" x-ref="menu" popover="auto" role="menu" aria-label="Készletprobléma műveletei" @toggle="changed($event)" @keydown="navigate($event)" @focusout="leave($event)" class="app-action-menu fixed max-h-[calc(100dvh-2rem)] w-64 max-w-[calc(100vw-2rem)] overflow-y-auto rounded-lg border border-gray-200 bg-white p-1 text-left text-sm text-gray-700 shadow-xl">
            @if($filters['mode']==='local' && $scope->canInspect((int)$row->warehouse_id))<a role="menuitem" href="{{ route('stock.replenishment',['stock'=>$row->id,'context'=>$context]) }}" class="block rounded-md px-3 py-3 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Utánpótlás részletei</a>
            @elseif($filters['mode']==='global' && $scope->read->hasLocal())<a role="menuitem" href="{{ route('stock.shortages',array_replace($filters,['scope'=>'local','mode'=>'local','status'=>'all','product_id'=>$row->product_id])) }}" class="block rounded-md px-3 py-3 hover:bg-indigo-50 focus:bg-indigo-50 focus:outline-none">Helyi készletsorok</a>
            @else<p class="px-3 py-3 text-xs text-gray-500">Részletes utánpótlási hozzáférés szükséges.</p>@endif
        </div>
    </div>
@break
@endswitch
