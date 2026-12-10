<section data-abc-chart class="min-w-0 rounded-lg border border-gray-200 bg-white p-4">
    <h2 class="font-semibold">Kumulált értékhozzájárulás <x-context-help concept="abc_share" /></h2>
    @if($abcChart['points'])
    <p class="mt-1 text-xs text-gray-600">{{ $abcChart['count'] }} besorolt termék · {{ $classification['groups']['zero']['count'] }} nulla értékű · {{ $classification['groups']['unknown']['count'] }} nem besorolható.</p>
    <div class="relative mt-3" x-data="analysisChart(@js($abcChart['points']))" @pointerleave="hoveredIndex=null" @keydown.escape.window="dismissed=true" @resize.window.debounce.75ms="position()" @scroll.window.throttle.50ms="position()">
        <p class="text-xs text-gray-500">Kumulált értékarány (%)</p>
        <div class="overflow-x-auto" @scroll.throttle.50ms="position()">
        <svg data-abc-plot x-ref="targets" role="group" aria-label="ABC kumulált diagram" viewBox="0 0 1000 285" class="h-auto w-full min-w-[800px]">
            @foreach($abcChart['bands'] as $band)
                <rect data-abc-band="{{ $band['class'] }}" data-start-rank="{{ $band['start'] }}" data-end-rank="{{ $band['end'] }}" x="{{ 60+$band['x']*9.2 }}" y="25" width="{{ $band['width']*9.2 }}" height="210" fill="{{ ['A'=>'#4f46e5','B'=>'#0284c7','C'=>'#0d9488'][$band['class']] }}" opacity=".07" />
                <text x="{{ 60+($band['x']+$band['width']/2)*9.2 }}" y="16" text-anchor="middle" font-size="16" fill="{{ ['A'=>'#4f46e5','B'=>'#0284c7','C'=>'#0d9488'][$band['class']] }}">{{ $band['class'] }}</text>
            @endforeach
            @foreach([0,20,40,60,80,100] as $tick)
                <line x1="60" x2="980" y1="{{ 235-$tick*2.1 }}" y2="{{ 235-$tick*2.1 }}" stroke="#e5e7eb" />
                <text x="51" y="{{ 240-$tick*2.1 }}" text-anchor="end" font-size="16" fill="#4b5563">{{ $tick }}%</text>
            @endforeach
            @foreach($abcChart['thresholds'] as $threshold)
                <line data-abc-threshold="{{ $threshold['value'] }}" x1="60" x2="980" y1="{{ 235-(float)$threshold['value']*2.1 }}" y2="{{ 235-(float)$threshold['value']*2.1 }}" stroke="#6b7280" stroke-dasharray="5 5" />
            @endforeach
            <path d="M60 25V235H980" fill="none" stroke="#6b7280" />
            @foreach($abcChart['bands'] as $band)
                @php
                    $segment=array_filter($abcChart['points'],fn($point)=>$point['rank']>=$band['start'] && $point['rank']<=$band['end']);
                    $coordinates=implode(' ',array_map(fn($point)=>(60+$point['x']*9.2).','. (25+$point['y']*2.1),$segment));
                @endphp
                <polyline points="{{ $coordinates }}" fill="none" stroke="{{ ['A'=>'#4f46e5','B'=>'#0284c7','C'=>'#0d9488'][$band['class']] }}" stroke-width="3" />
                <circle data-abc-endpoint="{{ $band['class'] }}" data-rank="{{ $band['end'] }}" data-percent="{{ $band['percent'] }}" cx="{{ 60+$band['end']*920/$abcChart['count'] }}" cy="{{ 235-(float)$band['percent']*2.1 }}" r="5" fill="{{ ['A'=>'#4f46e5','B'=>'#0284c7','C'=>'#0d9488'][$band['class']] }}" />
            @endforeach
            @foreach($abcChart['points'] as $index=>$point)
                <circle data-chart-target tabindex="0" role="button" aria-label="{{ $point['label'].' · '.$point['detail'].' · '.$point['value'] }}" cx="{{ 60+$point['x']*9.2 }}" cy="{{ 25+$point['y']*2.1 }}" r="7" fill="transparent" stroke="transparent" class="cursor-pointer focus:stroke-indigo-600 hover:stroke-indigo-600" @pointerenter="hover({{ $index }},$event)" @focus="focus({{ $index }})" @blur="focusedIndex=null" @click="focus({{ $index }})" @keydown.enter.prevent="focus({{ $index }})" @keydown.space.prevent="focus({{ $index }})" @keydown.arrow-right.prevent="focusDay({{ $index+1 }})" @keydown.arrow-left.prevent="focusDay({{ $index-1 }})" />
            @endforeach
            @foreach($abcChart['ticks'] as $rank)
                <text x="{{ 60+$rank*920/$abcChart['count'] }}" y="257" text-anchor="middle" font-size="16" fill="#4b5563">{{ $rank }}</text>
            @endforeach
            <text x="520" y="280" text-anchor="middle" font-size="16" fill="#4b5563">Termékek eredeti értékrangsora (db)</text>
        </svg>
        </div>
        @include('products.chart-tooltip',['flow'=>false])
    </div>
    <div class="mt-3 flex flex-wrap gap-3 text-xs text-gray-600">@foreach($abcChart['thresholds'] as $threshold)<span>Szaggatott vonal: {{ $threshold['label'] }} {{ $threshold['value'] }}%</span>@endforeach</div>
    <ul class="mt-2 flex flex-wrap gap-3 text-xs">@foreach($abcChart['bands'] as $band)<li><strong>{{ $band['class'] }} tényleges vége:</strong> {{ $band['end'] }}. termék · {{ $band['label'] }}</li>@endforeach</ul>
    <p class="mt-2 text-xs text-gray-500">A célküszöb és a tényleges osztályhatár eltérhet. Hover, fókusz vagy érintés mutatja a pont részleteit; a nyílbillentyűk a rajz pontjai között lépnek. A ritkítás megőrzi a kezdőpontot és az összes osztályvégpontot.</p>
    @else
    <p role="status" class="mt-3 text-sm text-gray-600">Nulla vagy nem teljesen ismert összegből nincs normál ABC-görbe. {{ $classification['groups']['zero']['count'] }} nulla értékű · {{ $classification['groups']['unknown']['count'] }} nem besorolható termék. Az ismert részérték nem teljes elemzés.</p>
    @endif
</section>
