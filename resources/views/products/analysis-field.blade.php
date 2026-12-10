@switch($field)

@case('identity')<a href="{{ route('products.show',$item['id']) }}" class="font-semibold text-indigo-700 underline">{{ $item['name'] }}</a><p class="mt-1 break-all font-mono text-xs text-gray-500">{{ $item['sku'] }}</p>@if(!($compactIdentity??false) && !$item['movement_count'])<p class="mt-1 text-xs text-gray-600">Mozgás nélkül az időszakban · {{ $item['physical']>0?'Pozitív készlettel':'Készlet nélkül' }}{{ $item['new']?' · Új termék':'' }}{{ $item['never_moved']?' · Nincs ismert könyvelt mozgás':'' }}</p>@endif
@break

@case('category'){{ $item['category'] }}
@break

@case('quantity'){{ \App\Support\StockQuantity::format($item['quantity']) }}
@break

@case('available'){{ \App\Support\StockQuantity::format($item['available']) }}
@break

@case('external_in')
@case('external_out'){{ \App\Support\StockQuantity::format($item[$field]) }}
@break

@case('status')
<p @class(['font-medium', 'text-red-700'=>$item['physical']===0])>{{ $item['physical']===0?'Kifogyott':'Van készlet' }}</p>
@if($item['low'])<p class="text-xs font-medium text-red-700">Minimum alatt</p>@endif
@if($item['available']===null)<p class="text-xs font-medium text-amber-800">Ismeretlen elérhetőség</p>@endif
<p class="mt-1 text-xs text-gray-600">{{ $item['movement_count']?'Van könyvelt mozgás':'Mozgás nélkül az időszakban' }}{{ $item['new']?' · Új termék':'' }}{{ $item['never_moved']?' · Nincs ismert könyvelt mozgás':'' }}</p>
@break

@case('price'){{ \App\Support\StockValue::format($item['price']) }} Ft
@break

@case('value'){{ $item['value']===null?'Nem állapítható meg':\App\Support\StockValue::format($item['value']).' Ft' }}
@break

@case('shares')<div class="grid grid-cols-2 gap-3"><p>Egyedi: {{ $item['share'] ?? 'Nem értelmezhető' }}</p><p>Kumulált: {{ $item['cumulative'] ?? 'Nem értelmezhető' }}</p></div>
@break

@case('class')<span data-abc-class class="rounded bg-indigo-50 px-2 py-1 font-semibold text-indigo-800">{{ ['zero'=>'Nulla értékű','unknown'=>'Nem besorolható'][$item['class']] ?? $item['class'] }}</span>
@break

@endswitch
