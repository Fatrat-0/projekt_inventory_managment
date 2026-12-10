@extends('pdf.layout', ['documentTitle'=>'Raktári statisztika'])
@section('content')
@if($options['show_summary'] ?? false)
@include('pdf.summary', ['metrics'=>['Fizikai készlet'=>\App\Support\StockQuantity::format($inventorySummary['physical']), 'Kitárolható készlet'=>\App\Support\StockQuantity::format($inventorySummary['available']), ...(($readAccess?->values() ?? true)?['Fizikai készletérték'=>\App\Support\StockValue::format($inventorySummary['stock_value']).' Ft']:[])]])
@if($readAccess?->values() ?? true)<p class="muted">Aktuális egységárakon alapuló nyilvántartási érték.</p>@endif
@endif
@php($pairedCapacity = $options['orientation'] === 'landscape' && $options['show_weight'] && $options['show_pallets'])
@if($pairedCapacity)
<table class="capacity-pair"><tr><td>@include('pdf.chart', ['chart'=>$report->charts['weight'], 'key'=>'weight'])</td><td>@include('pdf.chart', ['chart'=>$report->charts['pallets'], 'key'=>'pallets'])</td></tr></table>
@endif
@foreach($report->charts as $key=>$chart)
@continue($pairedCapacity && in_array($key,['weight','pallets'],true))
@if($options['show_'.$key])
@include('pdf.chart', compact('chart','key'))
@endif
@endforeach
@if(($options['show_distribution'] ?? false) && isset($warehouseBars))
@include('pdf.distribution', ['bars'=>$warehouseBars, 'metric'=>$options['distribution_metric'] ?? 'available'])
@endif
@if($options['show_counters'])<h2>Tárhelyek és átmozgatások</h2>
@include('pdf.summary', ['metrics'=>collect($report->counters)->mapWithKeys(fn($counter)=>[$counter['label']=>$counter['value']])])
@endif
@if($options['show_notes'])<p class="muted">{{ \App\Support\WarehouseStatisticsReport::CAPACITY_NOTE }}</p>
@endif
@endsection
