@php($svg = view('warehouses.statistics-ring', $chart)->render())
@php($size = min(4.2, 36 / max(1, mb_strlen($presentation['value']))))
@php(ob_start())
<text x="20" y="20.5" text-anchor="middle" font-family="DejaVu Sans" font-size="{{ $size }}" font-weight="bold" fill="#202630" stroke="none">{{ $presentation['value'] }}</text>
<text x="20" y="25" text-anchor="middle" font-family="DejaVu Sans" font-size="2" fill="#556071" stroke="none">{{ $chart['valueLabel'] }}</text>
@php($label = ob_get_clean())
{!! str_replace('</svg>', $label.'</svg>', $svg) !!}
