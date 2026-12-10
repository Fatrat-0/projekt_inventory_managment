@switch($field)
@case('identity')
<a href="{{ route('partners.statistics',array_replace(\Illuminate\Support\Arr::only($filters,['warehouse_id','category_id','product_id','date_from','date_to','context']),['partner_id'=>$item['id']])) }}" class="break-words font-semibold text-indigo-700 underline">{{ $item['name'] }}</a><span class="ml-1 text-xs font-normal text-gray-500">#{{ $item['id'] }}</span>
@if($item['archived'])<p class="mt-1 text-xs text-gray-500">Archivált a partnertörzsben</p>@endif
@if(!$item['movement_count'])<p class="mt-1 text-xs text-gray-500">Nincs forgalom a kijelölt hatókörben</p>@endif
@break
@case('type'){{ \App\Queries\PartnerAnalytics::TYPES[$item['type']] }}
@break
@case('external_in')
@case('external_out')
@case('return_in')
@case('return_out'){{ \App\Support\StockQuantity::format($item[$field]) }}
@break
@case('movement_count')
@case('product_count'){{ number_format($item[$field],0,',',' ') }}
@break
@case('latest'){{ $item['latest']?\Carbon\CarbonImmutable::parse($item['latest'],'UTC')->setTimezone('Europe/Budapest')->format('Y.m.d. H:i'):'Nincs mozgás az időszakban' }}
@break
@case('actions')<a href="{{ route('movements.index',array_filter(\Illuminate\Support\Arr::only($filters,['warehouse_id','category_id','product_id','date_from','date_to'])+['partner_id'=>$item['id'],'partner_analysis'=>'1'])) }}" class="inline-flex min-h-11 items-center text-xs text-indigo-700 underline">Mozgásnapló</a>
@break
@endswitch
