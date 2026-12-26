<x-guest-layout>
    <h1 class="mb-4 text-xl font-semibold text-gray-900">Bejelentkezés</h1>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('E-mail-cím')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required :autofocus="!old('email')" autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" :type="session('auth_error_type','error')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Jelszó')" />

            <x-password-input id="password" class="block mt-1 w-full"

                            name="password"
                            required :autofocus="(bool) old('email') && !$errors->has('email')" autocomplete="current-password" />

            <x-input-error type="error" :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4"><x-primary-button variant="indigo" class="w-full">Bejelentkezés</x-primary-button></div>
    </form>
    <a class="mt-4 block text-center text-sm font-medium text-indigo-700 underline focus-visible:ring-2 focus-visible:ring-indigo-500" href="{{ route('password.request') }}">Hozzáférés helyreállítása</a>
    <p class="mt-2 text-sm text-gray-600">Elfelejtetted a jelszavad, vagy új jelszóbeállító hivatkozásra van szükséged?</p>
    <p class="mt-3 text-xs text-gray-500">Új hozzáférést a rendszergazdától kérhetsz.</p>
</x-guest-layout>
