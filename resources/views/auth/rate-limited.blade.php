<x-guest-layout>
    <h1 class="mb-4 text-xl font-semibold">Átmeneti próbálkozáskorlátozás</h1>
    <x-alert type="warning">{{ $message ?? 'Túl sok próbálkozás történt. Várj egy kicsit, majd tudatosan indítsd újra a műveletet.' }}</x-alert>
    <a class="mt-4 inline-flex min-h-11 items-center text-indigo-700 underline" href="{{ route('login') }}">Vissza a bejelentkezéshez</a>
</x-guest-layout>
