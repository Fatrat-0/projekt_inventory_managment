@php($presentation = \App\Support\StatisticsPresentation::chart($chart, $key ?? 'stock'))
<section class="chart-block">
<h2>{{ $chart['title'] }}</h2>
@if($presentation['draw'])
<table class="chart-layout"><tr>
<td style="width:31%"><img class="ring" src="data:image/svg+xml;base64,{{ base64_encode(view('pdf.ring', compact('chart','presentation'))->render()) }}" alt=""></td>
<td>
@include('pdf.chart-legend')</td>
</tr></table>
@else
<p class="metric">{{ $presentation['value'] }} · {{ $chart['valueLabel'] }}</p>
@if($presentation['note'])<p class="warning">{{ $presentation['note'] }}</p>
@endif
@include('pdf.chart-legend')
@endif
@if($options['show_notes'] ?? true)<p class="muted">{{ $chart['subtitle'] }}</p>
@endif
</section>
