@php($displayTitle = \App\Support\PdfPresentation::title($options ?? [], $documentTitle ?? 'Raktári dokumentum'))
<div class="footer">{{ \Illuminate\Support\Str::limit($displayTitle, 62) }} · {{ \App\Support\BusinessTime::format($exportedAt ?? now()) }}<span class="page">. oldal</span></div>
<header class="header">
    <h1>{{ $displayTitle }}</h1>
    @if($displayTitle !== ($documentTitle ?? $displayTitle))<p class="muted">Dokumentumtípus: {{ $documentTitle }}</p>@endif
    <p class="muted">Készült: {{ \App\Support\BusinessTime::format($exportedAt ?? now()) }} · Az adatok a készítés időpontjának állapotát tükrözik.</p>
    @if(!empty($scope))<p class="scope-line">{{ $scope }}</p>@endif
</header>
