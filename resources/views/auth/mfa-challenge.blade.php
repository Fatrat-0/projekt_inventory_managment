<x-guest-layout>
    <form method="POST" action="{{ route('mfa.verify') }}" class="space-y-4" x-data="{saving:false, expired:false}" @mfa-expired.window="expired=true" @submit="if(saving || expired) $event.preventDefault(); else saving=true" @pageshow.window="saving=false">
        @csrf
        <x-mfa-code-mode prefix="mfa" challenge :initial="(bool) old('recovery',false)" />
        <x-mfa-countdown :$expires :restart="route('mfa.challenge')" />
        <x-primary-button variant="indigo" x-bind:disabled="saving || expired">Megerősítés</x-primary-button>
    </form>
    <p class="mt-3 text-xs text-gray-600">Ha sem a hitelesítőhöz, sem egy helyreállítási kódhoz nem férsz hozzá, kérj ellenőrzött adminisztrátori helyreállítást.</p>
    <form method="POST" action="{{ route('mfa.cancel') }}" class="mt-4">@csrf<button class="min-h-11 text-sm text-indigo-700 underline">Bejelentkezés megszakítása</button></form>
</x-guest-layout>
