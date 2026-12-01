@php($columnCount = ($options['orientation'] ?? 'portrait') === 'landscape' ? 3 : 2)
<table class="metric-grid"><tbody>
@foreach(collect($metrics)->chunk($columnCount) as $chunk)
<tr>
@foreach($chunk as $label=>$value)
<td colspan="{{ $loop->last ? $columnCount - $chunk->count() + 1 : 1 }}"><div class="metric-label">{{ $label }}</div><div class="metric-value{{ in_array($label, $criticalLabels ?? [], true) && is_numeric($value) && $value > 0 ? ' metric-critical' : '' }}">{{ $value }}</div></td>
@endforeach
</tr>
@endforeach
</tbody></table>
