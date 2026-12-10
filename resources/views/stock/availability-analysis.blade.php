@php
    $values=$analytics['summary'];
    $valid=$values['physical']!==null && $values['available']!==null && $values['direct']!==null && $values['physical']>=0
        && $values['available']>=0 && $values['direct']>=0 && $values['direct']<=$values['available'] && $values['available']<=$values['physical'];
@endphp
<section class="min-w-0 rounded-lg border border-gray-200 bg-white p-4" aria-labelledby="analysis-availability-title">
<h2 id="analysis-availability-title" class="font-semibold text-gray-900">Készletelérhetőség</h2>
<p class="mt-1 text-xs text-gray-600">Közös viszonyítási alap: a fizikai készlet. A közvetlenül kiadható mennyiség a kitárolható készlet része; a sávokat nem adjuk össze.</p>
<div class="mt-4 space-y-4">
@foreach(['physical'=>'Fizikai készlet','available'=>'Kitárolható készlet','direct'=>'Közvetlenül kiadható készlet'] as $key=>$label)
    @php($ratio=$valid && $values['physical']>0 ? \App\Support\StatisticsPresentation::percentage($values[$key],$values['physical']) : null)
    <div data-availability-comparison="{{ $key }}"><div class="flex flex-wrap justify-between gap-2 text-sm"><span>{{ $label }} <x-context-help :concept="$key" :label="$label.' értelmezése'" /></span><strong data-analysis-availability="{{ $key }}" class="tabular-nums">{{ \App\Support\StockQuantity::format($values[$key]) }} <span data-availability-percentage class="text-xs font-normal">{{ $ratio ?? ($valid?'Nincs fizikai készlet':'Nem állapítható meg megbízható arány') }}</span></strong></div>
    @if($ratio!==null)<div data-availability-bar aria-hidden="true" class="mt-2 h-2 overflow-hidden rounded bg-gray-100"><div class="h-full rounded bg-indigo-600" style="width: {{ \Brick\Math\BigDecimal::of($values[$key])->multipliedBy(100)->dividedBy($values['physical'],3,\Brick\Math\RoundingMode::HALF_UP) }}%"></div></div>@endif</div>
@endforeach
</div>
<dl class="mt-4 grid min-w-0 gap-3 border-t border-gray-100 pt-4 sm:grid-cols-2 xl:grid-cols-3">@foreach(['reserved'=>'Lefoglalt','staged'=>'Összekészített','quarantined'=>'Elkülönített','pending'=>'Betárolásra vár','inactive'=>'Inaktív tárhelyen'] as $key=>$label)<div class="min-w-0"><dt class="text-xs text-gray-600">{{ $label }} <x-context-help :concept="$key" :label="$label.' értelmezése'" /></dt><dd data-analysis-availability="{{ $key }}" class="mt-1 break-words text-sm font-semibold tabular-nums">{{ \App\Support\StockQuantity::format($values[$key]) }}</dd></div>@endforeach</dl>
<p class="mt-3 text-xs text-gray-500">A további állapotok részben átfednek egymással; összegük nem a fizikai készlet.</p>
</section>
