<x-guest-layout>
    <h1 class="mb-4 text-xl font-semibold text-gray-900">Hozzáférés helyreállítása</h1>
    <div class="mb-4 text-sm text-gray-600">
        Add meg a fiókod jelenlegi e-mail-címét. Ha jogosult vagy a hozzáférés helyreállítására, elküldjük a megfelelő hivatkozást.
    </div>
    <p class="mb-4 text-sm text-gray-600">Ha korábban már kaptál levelet, ellenőrizd azt is: a még használható hivatkozást az új igénylés nem cseréli le.</p>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" value="E-mail-cím" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error type="error" :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button variant="indigo">
                Helyreállítási hivatkozás kérése
            </x-primary-button>
        </div>
    </form>
    <a class="mt-4 block text-sm text-indigo-700 underline" href="{{ route('login') }}">Vissza a bejelentkezéshez</a>
</x-guest-layout>
