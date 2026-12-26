@php($iconVersion = substr(hash_file('sha256', public_path('favicon.svg')), 0, 12))
<link rel="icon" type="image/x-icon" sizes="16x16 32x32" href="{{ asset('favicon.ico') }}?v={{ $iconVersion }}">
<link rel="icon" type="image/svg+xml" sizes="any" href="{{ asset('favicon.svg') }}?v={{ $iconVersion }}">
