@props(['title'])
<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-gray-800">{{ $title }}</h1></x-slot>
    <x-slot name="pageActions">
        <x-module-navigation label="Profilnézetek">
            @foreach(\App\Support\AppNavigation::PROFILE_TABS as $profileRoute => $profileLabel)
                <x-topbar-action :href="route($profileRoute)" :label="$profileLabel" :short-label="$profileLabel" :icon="match($profileRoute) { 'profile.edit' => 'user', 'profile.password' => 'lock', 'profile.sessions' => 'monitor', default => 'shield' }" :current="request()->routeIs($profileRoute)" />
            @endforeach
        </x-module-navigation>
    </x-slot>
    <div class="app-page profile-page" data-profile-page><div class="profile-workspace">{{ $slot }}</div></div>
</x-app-layout>
