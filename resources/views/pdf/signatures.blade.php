@php($signatureLabels = $signatureLabels ?? ['Végrehajtó / átadó', 'Ellenőrző / átvevő'])
<table class="signatures"><tr>
    @foreach($signatureLabels as $signature)
        @php($signature = is_array($signature) ? $signature : ['label' => $signature])
        <td class="signature-cell" style="width: {{ 100 / count($signatureLabels) }}%"><div class="signature-block">
            <div class="signature-line"></div>
            <div class="signature-label">@if($signature['strong'] ?? false)<strong>{{ $signature['label'] }}</strong>@else{{ $signature['label'] }}@endif @isset($signature['detail'])<br>{{ $signature['detail'] }}@endisset</div>
        </div></td>
    @endforeach
</tr></table>
