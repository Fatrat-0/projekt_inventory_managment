<x-guest-layout :password-setup="$passwordNeeded ?? false">
    @if($valid)<h1 class="text-xl font-semibold mb-4">{{ $content['title'] }}</h1>@endif
    <x-auth-session-status class="mb-4" :status="session('status')" />
    <x-input-error type="error" :messages="$errors->all()" class="mb-4" />
    @if($valid)
        <p class="mb-4 text-sm text-gray-600">{{ $content['description'] }}</p>
        <form method="POST" action="{{ route('account.action.store', ['token' => $token]) }}">
            @csrf
            @if($passwordNeeded)
                <x-input-label for="password" value="Új jelszó" />
                <x-password-input :new-password="true" id="password" name="password" required autocomplete="new-password" class="block w-full mt-1" />
                <x-input-label for="password_confirmation" value="Új jelszó megerősítése" class="mt-4" />
                <x-password-input id="password_confirmation" name="password_confirmation" required autocomplete="new-password" class="block w-full mt-1" />
            @else
                <p class="text-sm text-gray-600">A megerősítéssel igazolod a hivatkozást fogadó e-mail-cím birtoklását.</p>
            @endif
            <x-primary-button variant="indigo" class="mt-4">{{ $content['button'] }}</x-primary-button>
        </form>
    @else
        @include('auth.invalid-link-content')
    @endif
    <a class="block mt-4 text-indigo-600 underline" href="{{ route('login') }}">Vissza a bejelentkezéshez</a>
</x-guest-layout>
