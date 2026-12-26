<section>
    @php
        $draftName = is_string(old('name')) ? old('name') : $user->name;
        $draftEmail = is_string(old('email')) ? old('email') : $user->email;
    @endphp
    <header>
        <h2 class="text-lg font-medium text-gray-900">
            {{ 'Profiladatok' }}
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            {{ 'A neved és az e-mail-címed módosítása.' }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-6 space-y-6"
        data-native-form :aria-busy="submitting" x-data="{ ...formState(@js(['name' => $user->name, 'email' => $user->email, 'current_password' => ''])), email: '', savedEmail: @js($user->email) }" x-init="email = $el.elements.email.value"
        @pageshow.window="if ($event.persisted) { email = $el.elements.email.value; $el.elements.namedItem('current_password').value = '' }">
        @csrf
        @method('patch')

        <div>
            <x-input-label for="name" value="Név" required />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="$draftName" required autofocus autocomplete="name" aria-describedby="profile-name-error" :aria-invalid="$errors->has('name') ? 'true' : 'false'" />
            <x-input-error id="profile-name-error" class="mt-2" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="email" value="E-mail" required />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="$draftEmail" x-model="email" required autocomplete="username" aria-describedby="profile-email-error" :aria-invalid="$errors->has('email') ? 'true' : 'false'" />
            <x-input-error id="profile-email-error" class="mt-2" :messages="$errors->get('email')" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <div>
                    <p class="text-sm mt-2 text-gray-800">
                        {{ 'Az e-mail-címed még nincs megerősítve.' }}

                        <button form="send-verification" class="underline text-sm text-gray-600 hover:text-gray-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                            {{ 'Megerősítő e-mail újraküldése' }}
                        </button>
                    </p>

                    @if (session('status') === 'verification-link-sent')
                        <x-alert type="info" class="mt-2">
                            {{ 'A megerősítő levél átadását kezdeményeztük.' }}
                        </x-alert>
                    @endif
                </div>
            @elseif($user->hasVerifiedEmail())
                <p class="mt-2 text-sm font-medium text-green-700" role="status">E-mail-cím hitelesítve.</p>
            @endif
        </div>

        <div x-show="email.trim() !== savedEmail" @if(trim($draftEmail) === $user->email) style="display: none" @endif>
            <x-input-label for="profile-email-password" value="Jelenlegi jelszó e-mail-cím módosításához" />
            <x-password-input id="profile-email-password" name="current_password" autocomplete="current-password" aria-describedby="profile-email-password-error" :aria-invalid="$errors->has('current_password') ? 'true' : 'false'"
                x-bind:required="email.trim() !== savedEmail" x-bind:disabled="email.trim() === savedEmail" class="mt-1 block w-full" />
            <x-input-error id="profile-email-password-error" class="mt-2" :messages="$errors->get('current_password')" />
        </div>

        <div class="flex flex-wrap items-center gap-4">
            <x-primary-button variant="indigo" x-bind:disabled="submitting" x-text="submitting ? 'Mentés…' : 'Profil mentése'">Profil mentése</x-primary-button>
            <p x-cloak x-show="dirty && !submitting" class="text-sm text-amber-900">Mentetlen módosítások</p>
            @if (session('status') === 'profile-updated')
                <x-alert type="success">A profiladatokat mentettük.</x-alert>
            @endif
        </div>
    </form>
</section>
