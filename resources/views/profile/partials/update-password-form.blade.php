<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ 'Jelszó módosítása' }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            {{ 'Használj hosszú, egyedi jelszót. A jelszómezőket hiba után újra ki kell tölteni.' }}
        </p>
    </header>

    <form method="post" action="{{ route('password.update') }}" class="mt-6 space-y-6" data-native-form :aria-busy="submitting" x-data="formState(@js(['current_password' => '', 'password' => '', 'password_confirmation' => '']))">
        @csrf
        @method('put')

        <div>
            <x-input-label for="update_password_current_password" value="Jelenlegi jelszó" required />
            <x-text-input id="update_password_current_password" name="current_password" type="password" required aria-describedby="update-password-current_password-error" :aria-invalid="$errors->updatePassword->has('current_password') ? 'true' : 'false'" class="mt-1 block w-full" autocomplete="current-password" />
            <x-input-error id="update-password-current_password-error" :messages="$errors->updatePassword->get('current_password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="update_password_password" value="Új jelszó" required />
            <x-text-input id="update_password_password" name="password" type="password" required aria-describedby="update-password-password-error" :aria-invalid="$errors->updatePassword->has('password') ? 'true' : 'false'" class="mt-1 block w-full" autocomplete="new-password" />
            <x-input-error id="update-password-password-error" :messages="$errors->updatePassword->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="update_password_password_confirmation" value="Új jelszó megerősítése" required />
            <x-text-input id="update_password_password_confirmation" name="password_confirmation" type="password" required aria-describedby="update-password-password_confirmation-error" :aria-invalid="$errors->updatePassword->has('password_confirmation') ? 'true' : 'false'" class="mt-1 block w-full" autocomplete="new-password" />
            <x-input-error id="update-password-password_confirmation-error" :messages="$errors->updatePassword->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex flex-wrap items-center gap-4">
            <x-primary-button variant="indigo" x-bind:disabled="submitting" x-text="submitting ? 'Mentés…' : 'Jelszó módosítása'">Jelszó módosítása</x-primary-button>
            <p x-cloak x-show="dirty && !submitting" class="text-sm text-amber-900">Mentetlen módosítások</p>
            @if (session('status') === 'password-updated')
                <p role="status" class="text-sm font-medium text-green-800">A jelszót módosítottuk.</p>
            @endif
        </div>
    </form>
</section>
