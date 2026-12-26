<x-guest-layout>
    <h1 class="mb-4 text-xl font-semibold text-gray-900">E-mail-cím hitelesítése</h1>
    @if(session('status') && session('status') !== 'verification-link-sent')<x-auth-session-status class="mb-4" :status="session('status')" />@endif
    <x-input-error type="error" :messages="$errors->all()" class="mb-4" />
    <div class="mb-4 text-sm text-gray-600">
        A folytatáshoz igazold az e-mail-címedet. Kérj hivatkozást az alábbi gombbal.
    </div>

    @if (session('status') == 'verification-link-sent')
        <x-alert type="info" class="mb-4">
            A levél átadását kezdeményeztük.
        </x-alert>
    @endif

    <div class="mt-4 flex items-center justify-between">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf

            <div>
                <x-primary-button variant="indigo">
                    Hitelesítő hivatkozás kérése
                </x-primary-button>
            </div>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                Kijelentkezés
            </button>
        </form>
    </div>
</x-guest-layout>
