{{ $brand }}
{{ $content['title'] }}

Üdvözlünk!

{{ $content['description'] }}

{{ $content['button'] }}:
{{ $url }}

A hivatkozás egyszer használható, és {{ $minutes }} percig érvényes.
@isset($recovery)

Lejárt a hivatkozás?
{{ $recovery['text'] }}
{{ $recovery['label'] }}: {{ $recovery['url'] }}

@endisset
Ha nem számítottál erre az üzenetre, ne használd fel a hivatkozást, és kérj segítséget a rendszergazdától.
Ha a hivatkozás nem nyitható meg, másold a böngésződ címsorába.

Üdvözlettel:
{{ $brand }} csapata

Automatikus biztonsági értesítés a {{ $brand }} alkalmazástól. Kérjük, erre a levélre ne válaszolj.
