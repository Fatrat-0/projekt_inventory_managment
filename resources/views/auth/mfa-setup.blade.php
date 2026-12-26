<x-guest-layout password-setup>
    <h1 class="text-xl font-semibold">Hitelesítő alkalmazás beállítása</h1>
    <p hidden data-mfa-history-notice class="my-3 text-sm text-amber-900">A bizalmas beállítási adatokat a lap elhagyásakor töröltük. A folytatáshoz frissítsd az oldalt; a szerver ismét ellenőrzi az érvényességet.</p>
    <x-auth-session-status :status="session('status')" class="mt-3" />
    <x-mfa-steps :step="$flow ? 2 : 1" />
    @if(\App\Support\MfaState::required($user))<p class="mb-3 text-sm font-semibold text-amber-900">Beállítása kötelező a szerepköröd alapján.</p>@endif
    <x-input-error type="error" :messages="$errors->all()" />
    @if(\App\Support\MfaState::broken($user))
        <p role="alert" class="my-3 text-sm text-red-700">A fiók kétlépcsős hitelesítési adatai hiányosak. Kérj ellenőrzött adminisztrátori helyreállítást. A jelszó önmagában nem kapcsolhatja ki vagy írhatja felül a védelmet.</p>
    @elseif($flow)
        <div x-data="{expired:false, saving:false}" @mfa-expired.window="expired=true" @pageshow.window="saving=false">
        <p class="text-sm font-semibold text-amber-900">{{ \App\Support\MfaState::active($user) ? 'Hitelesítőcsere folyamatban – a régi hitelesítő továbbra is aktív' : 'Beállítás folyamatban' }}</p>
        <ol class="my-3 list-decimal space-y-1 pl-5 text-sm text-gray-600"><li>Nyiss meg egy hitelesítő alkalmazást, például Google Authenticator, Microsoft Authenticator vagy Aegis.</li><li>Adj hozzá új fiókot, és olvasd be az alábbi QR-kódot.</li><li>Add meg az új alkalmazásban megjelenő hatjegyű kódot.</li></ol>
        <x-mfa-countdown :expires="$flow['expires']" />
        <div x-show="!expired">
        <div class="mx-auto w-60 max-w-full [&>svg]:h-auto [&>svg]:max-w-full" data-mfa-qr>{!! $svg !!}</div>
        <p class="my-2 text-xs text-gray-600">A hitelesítőben megjelenő fióknév: {{ $accountLabel }}</p>
        <details x-data="mfaCopy()" @toggle="if (!$el.open) resetCopy()" @mfa-clear.window="if (!$event.detail?.root || $event.detail.root.contains($el)) resetCopy()" class="my-4">
        <summary class="min-h-11 cursor-pointer py-3 text-sm font-medium text-indigo-700">Nem tudod beolvasni a QR-kódot?</summary>
        <label for="setup-key" class="mt-3 block text-sm font-medium">Kézi beállítási kulcs</label>
        <textarea id="setup-key" readonly rows="3" autocomplete="off" class="mt-1 w-full resize-none rounded-md border-gray-300 font-mono text-xs" data-mfa-secret x-ref="key">{{ $flow['secret'] }}</textarea>
        <x-secondary-button variant="neutral" type="button" @click="copy($refs.key)" x-bind:disabled="copying">Kulcs másolása</x-secondary-button>
        <p role="status" class="text-sm text-gray-600" x-text="notice"></p>
        <p class="my-2 text-xs text-gray-600">Időalapú kód (TOTP), SHA-1, 6 számjegy, 30 másodperc. A kulcsot ne oszd meg. Az összecsukás csak a képernyőn rejti el.</p>
        </details>
        <form method="POST" action="{{ route('mfa.activate') }}" class="mt-4 space-y-3" @submit="if(saving || expired) $event.preventDefault(); else saving=true">@csrf
            <x-mfa-code-input id="setup-code" label="Az új alkalmazás hatjegyű kódja" />
            <x-primary-button variant="indigo" x-bind:disabled="saving || expired">Aktiválás és helyreállítási kódok</x-primary-button>
        </form>
        </div></div>
    @else
        <p class="my-3 text-sm">{{ \App\Support\MfaState::active($user) ? 'Hitelesítőcseréhez erősítsd meg a jelszavadat és a jelenlegi második tényezőt. A régi hitelesítő a csere véglegesítéséig megmarad.' : 'A továbblépéshez erősítsd meg a jelenlegi jelszavadat. Ezután párosíthatod a hitelesítő alkalmazást.' }}</p>
        <form method="POST" action="{{ route('mfa.start') }}" class="space-y-4">@csrf
            <x-mfa-credentials :factor="\App\Support\MfaState::active($user)" prefix="setup" />
            <x-primary-button variant="indigo">Beállítás indítása</x-primary-button>
        </form>
    @endif
    <form method="POST" action="{{ route('mfa.cancel') }}" class="mt-4">@csrf<button class="min-h-11 text-sm text-indigo-700 underline">Beállítás megszakítása</button></form>
</x-guest-layout>
