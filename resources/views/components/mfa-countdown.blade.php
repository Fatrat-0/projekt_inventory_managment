@props(['expires', 'restart' => null])
<div x-data="mfaCountdown(@js(['expires' => (int) $expires, 'now' => now()->timestamp]))" class="my-4 text-sm" data-mfa-countdown>
    <p x-show="!expired">A folyamat hátralévő ideje: <strong x-text="time"></strong>. Ez nem a hitelesítőkód érvényességi ideje.</p>
    <x-alert type="warning" x-cloak x-show="expired">A folyamat lejárt. Kezdd újra az ellenőrzést vagy a beállítást.</x-alert>
    <a x-cloak x-show="expired" href="{{ $restart ?? route('mfa.setup') }}" class="inline-flex min-h-11 items-center text-indigo-700 underline">Biztonságos újrakezdés</a>
    <noscript>A folyamat lejárata: {{ \App\Support\BusinessTime::local((int)$expires)->format('H:i:s') }}. A szerver ellenőrzi az érvényességet.</noscript>
</div>
