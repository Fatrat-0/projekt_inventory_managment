<x-guest-layout>
    @include('auth.invalid-link-content')
    <a class="mt-4 block text-sm text-indigo-700 underline" href="{{ route('login') }}">Vissza a bejelentkezéshez</a>
</x-guest-layout>
