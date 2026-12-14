@php
    $series=$flowSeries??\App\Queries\ProductAnalytics::FLOW_LABELS;
    $colors=['external_in'=>'#2563eb','external_out'=>'#15803d','return_in'=>'#c2410c','return_out'=>'#a21caf','internal_in'=>'#0891b2','internal_out'=>'#ca8a04','scrap'=>'#475569'];
    $width=max(640,count($flowChart)*42);$plot=$width-65;$unit=$plot/max(1,count($flowChart));
@endphp
<section data-period-flow @if(($flowKind??'product')==='partner') data-partner-flow @else data-product-flow @endif class="min-w-0 rounded-lg border border-gray-200 bg-white p-4" x-data="analysisChart(@js($flowChart))">
    <h2 class="font-semibold">{{ $flowTitle??'Időszaki könyvelt termékforgalom' }}</h2>
    <p class="mt-1 text-xs text-gray-600">{{ ['day'=>'Napi','week'=>'Heti','month'=>'Havi'][$analytics['grain']] }} bontás, Budapest. Mennyiség (db), nem műveletszám. {{ ($flowKind??'product')==='partner'?'A normál külső forgalom és a két visszáruirány külön sorozat; a kiadás bruttó mennyiség.':'A belső mozgatás és a visszáru külön sorozat; a kiadás bruttó mennyiség.' }}</p>
    @if(!empty($flowNote))<p class="mt-1 text-xs text-gray-600">{{ $flowNote }}</p>@endif
    <fieldset class="mt-3 flex flex-wrap gap-2"><legend class="sr-only">Megjelenített mozgássorozatok</legend>
        @foreach($series as $key=>$label)<label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-gray-200 px-2 py-1 text-xs"><input type="checkbox" data-flow-series="{{ $key }}" :checked="enabled.includes('{{ $key }}')" @change="toggle('{{ $key }}'); @if(($flowKind??'product')==='product') $dispatch('product-flow-changed', enabled) @else $dispatch('partner-flow-changed', enabled) @endif" class="rounded border-gray-300 text-indigo-600"><span class="h-2 w-2 rounded" style="background:{{ $colors[$key] }}" aria-hidden="true"></span>{{ $label }}</label>@endforeach
    </fieldset>
    <p x-show="!enabled.length" x-cloak role="status" class="mt-2 text-sm text-gray-600">Válassz legalább egy mozgássorozatot.</p>
    <div class="relative mt-3" @pointerleave="hoveredIndex=null" @keydown.escape.window="dismissed=true" @resize.window.debounce.75ms="position()" @scroll.window.throttle.50ms="position()">
        <div class="overflow-x-auto" @scroll.throttle.50ms="position()">
        <svg x-ref="targets" role="group" aria-label="Időszaki forgalom oszlopdiagramja" viewBox="0 0 {{ $width }} 270" style="min-width:{{ $width }}px" class="h-64 w-full">
            @foreach([0,1,2,3,4] as $tick)<line x1="55" x2="{{ $width-10 }}" y1="{{ 225-$tick*50 }}" y2="{{ 225-$tick*50 }}" stroke="#e5e7eb" /><text x="48" y="{{ 230-$tick*50 }}" text-anchor="end" font-size="11" fill="#4b5563" x-text="format(axisStep*{{ $tick }})"></text>@endforeach
            @foreach($flowChart as $index=>$day)
                @foreach($series as $key=>$label)<rect data-flow-bar="{{ $key }}" x="{{ 55+$index*$unit+($loop->index+1)*$unit/9 }}" width="{{ max(1,$unit/10) }}" :y="225-barHeight(days[{{ $index }}],'{{ $key }}')" :height="barHeight(days[{{ $index }}],'{{ $key }}')" fill="{{ $colors[$key] }}" />@endforeach
                <rect data-chart-target data-flow-date="{{ $day['date'] }}" x="{{ 55+$index*$unit }}" y="25" width="{{ $unit }}" height="200" fill="transparent" tabindex="0" role="button" aria-label="{{ $day['label'].' · '.implode(' · ',array_map(fn($key)=>$series[$key].': '.$day['flows'][$key].' db',array_keys($series))) }}" class="cursor-pointer focus:stroke-indigo-600 hover:stroke-indigo-600" @pointerenter="hover({{ $index }},$event)" @focus="focus({{ $index }})" @blur="focusedIndex=null" @click="focus({{ $index }})" @keydown.enter.prevent="focus({{ $index }})" @keydown.space.prevent="focus({{ $index }})" @keydown.arrow-right.prevent="focusDay({{ $index+1 }})" @keydown.arrow-left.prevent="focusDay({{ $index-1 }})" />
                @if($index%max(1,(int)ceil(count($flowChart)/8))===0 || $loop->last)<text x="{{ 55+($index+.5)*$unit }}" y="247" text-anchor="middle" font-size="11" fill="#4b5563">{{ substr($day['date'],5) }}</text>@endif
            @endforeach
            <text x="{{ $width/2 }}" y="267" text-anchor="middle" font-size="12" fill="#4b5563">Időszak (Budapest)</text>
        </svg>
        </div>
        @include('products.chart-tooltip',['flow'=>true])
    </div>
    @if(!collect($flowChart)->contains(fn($day)=>array_sum($day['flows'])>0))<p class="mt-2 text-sm text-gray-600">Nincs könyvelt forgalom a kiválasztott időszakban.</p>@endif
    <p class="mt-2 text-xs text-gray-500">A mozgás nélküli időegységek is szerepelnek. A pontos értékek hoverrel, billentyűzetes fókusszal és érintéssel elérhetők. Hosszabb időszaknál a diagram oldalra görgethető.</p>
    <details class="mt-3"><summary class="min-h-11 cursor-pointer py-3 text-sm font-medium">Forgalmi adatok táblázatban</summary><div class="max-h-80 overflow-auto"><table class="w-full text-right text-xs"><thead><tr><th scope="col" class="p-2 text-left">Időszak</th>@foreach($series as $label)<th scope="col" class="p-2">{{ $label }}</th>@endforeach</tr></thead><tbody>@foreach($flowChart as $day)<tr class="border-t border-gray-100"><th scope="row" class="p-2 text-left font-normal">{{ $day['label'] }}</th>@foreach($day['flows'] as $quantity)<td class="p-2 tabular-nums">{{ \App\Support\StockQuantity::format($quantity) }}</td>@endforeach</tr>@endforeach</tbody></table></div></details>
</section>
