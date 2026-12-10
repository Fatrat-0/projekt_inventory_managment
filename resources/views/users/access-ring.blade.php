@php($ringColors=$ringColors ?? ['#4f46e5','#0284c7','#0d9488'])
<section data-access-ring="{{ $ringKey }}" class="min-w-0 rounded-lg border border-gray-200 bg-white p-4">
    <h2 class="font-semibold">{{ $title }}</h2><p class="mt-1 text-xs text-gray-500">{{ $description }}</p>
    @php($total=array_sum($parts))
    @if($total>0)<div class="relative mx-auto my-4 aspect-square w-48 max-w-full">@include('warehouses.statistics-ring',['total'=>$total,'parts'=>array_values($parts),'colors'=>$ringColors])<div class="pointer-events-none absolute inset-0 flex items-center justify-center px-8 text-center text-xl font-semibold">{{ $total }} fiók</div></div>@else<p role="status" class="my-4 rounded-md bg-gray-50 p-4 text-sm text-gray-600">Nincs fiók ebben a diagramkörben.</p>@endif
    <dl class="space-y-2 text-sm">@foreach($parts as $label=>$amount)<div class="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-2"><dt class="flex min-w-0 items-center gap-2"><span aria-hidden="true" class="h-2.5 w-2.5 shrink-0 rounded-full" style="background:{{ $ringColors[$loop->index] }}"></span><span class="break-words">{{ $label }}</span></dt><dd class="text-right tabular-nums"><strong>{{ $amount }} fiók</strong><span class="block text-xs text-gray-500">{{ \App\Support\StatisticsPresentation::percentage($amount,$total) }}</span></dd></div>@endforeach</dl>
</section>
