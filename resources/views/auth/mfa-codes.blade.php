<x-guest-layout password-setup security-codes>
    <h1 class="text-xl font-semibold">Helyreállítási kódok mentése</h1>
    <p hidden data-mfa-history-notice class="my-3 text-sm text-amber-900">A bizalmas adatokat a lap elhagyásakor töröltük. A korábbi kódok itt nem jeleníthetők meg újra. Térj vissza a profilhoz.</p>
    <x-alert type="success" class="my-3">A biztonsági művelet sikerült. Mentsd el az új helyreállítási kódokat.</x-alert>
    <x-mfa-steps :step="3" />
    <x-mfa-code-list :$codes />
</x-guest-layout>
