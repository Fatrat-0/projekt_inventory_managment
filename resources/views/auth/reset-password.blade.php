<x-guest-layout :password-setup="true">
    <h1 class="mb-4 text-lg font-semibold text-gray-900">Saját jelszó beállítása</h1>
    <form method="POST" action="{{ route('password.store') }}">
        @csrf

        <!-- Password Reset Token -->
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-input-error type="error" :messages="$errors->get('token')" class="mb-2" />

        <!-- Email Address -->
        <div>
            <x-input-label for="email" value="E-mail-cím" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email', $request->email)" required autofocus autocomplete="username" />
            <x-input-error type="error" :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" value="Új jelszó" />
            <x-password-input :new-password="true" id="password" class="block mt-1 w-full" name="password" required autocomplete="new-password" />
            <x-input-error type="error" :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm Password -->
        <div class="mt-4">
            <x-input-label for="password_confirmation" value="Jelszó megerősítése" />

            <x-password-input id="password_confirmation" class="block mt-1 w-full"

                                name="password_confirmation" required autocomplete="new-password" />

            <x-input-error type="error" :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button variant="indigo">
                Jelszó mentése
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
