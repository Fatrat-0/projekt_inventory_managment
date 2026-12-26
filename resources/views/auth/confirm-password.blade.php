<x-guest-layout>
    <h1 class="mb-4 text-xl font-semibold text-gray-900">Jelszó megerősítése</h1>
    <div class="mb-4 text-sm text-gray-600">
        A folytatáshoz erősítsd meg a jelenlegi jelszavadat.
    </div>

    <form method="POST" action="{{ route('password.confirm') }}">
        @csrf

        <!-- Password -->
        <div>
            <x-input-label for="password" :value="__('Jelszó')" />

            <x-password-input id="password" class="block mt-1 w-full"

                            name="password"
                            required autocomplete="current-password" />

            <x-input-error type="error" :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex justify-end mt-4">
            <x-primary-button variant="indigo">
                {{ __('Megerősítés') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
