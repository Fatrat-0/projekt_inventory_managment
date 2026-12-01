<!doctype html>
<html lang="hu"><head><meta charset="UTF-8"><title>{{ \App\Support\PdfPresentation::title($options ?? [], $documentTitle) }}</title>
@include('pdf.shared-style')
</head><body>
@include('pdf.shared-header')
@yield('content')
@if($options['show_signatures'] ?? false)@include('pdf.signatures')@endif
</body></html>
