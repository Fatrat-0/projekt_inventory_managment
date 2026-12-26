<!doctype html>
<html lang="hu"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $content['title'] }}</title></head>
<body style="margin:0;padding:0;background-color:#f3f4f6;color:#111827;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f3f4f6;"><tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background-color:#ffffff;border:1px solid #e5e7eb;">
<tr><td style="padding:24px;background-color:#4f46e5;color:#ffffff;font-size:22px;font-weight:bold;">{{ $brand }}</td></tr>
<tr><td style="padding:24px;font-size:16px;line-height:1.6;">
<h1 style="margin:0 0 20px;font-size:24px;line-height:1.3;">{{ $content['title'] }}</h1>
<p>Üdvözlünk!</p><p>{{ $content['description'] }}</p>
<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td bgcolor="#4f46e5" style="background-color:#4f46e5;border-radius:6px;">
<a href="{{ $url }}" style="display:inline-block;padding:14px 20px;border:1px solid #4f46e5;color:#ffffff;text-decoration:none;font-weight:bold;">{{ $content['button'] }}</a>
</td></tr></table>
<p>A hivatkozás egyszer használható, és {{ $minutes }} percig érvényes.</p>
@isset($recovery)
<p><strong>Lejárt a hivatkozás?</strong><br>{{ $recovery['text'] }}<br><a href="{{ $recovery['url'] }}" style="color:#4338ca;">{{ $recovery['label'] }}</a></p>
@endisset
<p>Ha nem számítottál erre az üzenetre, ne használd fel a hivatkozást, és kérj segítséget a rendszergazdától.</p>
<p>Ha a gomb nem működik, másold az alábbi hivatkozást a böngésződ címsorába:</p>
<p style="word-break:break-all;overflow-wrap:anywhere;font-size:13px;"><a href="{{ $url }}" style="color:#4338ca;">{{ $url }}</a></p>
<p>Üdvözlettel:<br>{{ $brand }} csapata</p>
</td></tr>
<tr><td style="padding:18px 24px;border-top:1px solid #e5e7eb;color:#4b5563;font-size:12px;line-height:1.5;">Automatikus biztonsági értesítés a {{ $brand }} alkalmazástól. Kérjük, erre a levélre ne válaszolj.</td></tr>
</table></td></tr></table>
</body></html>
