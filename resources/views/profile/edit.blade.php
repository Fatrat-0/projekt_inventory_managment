<x-app-layout>
    <x-slot name="header">
        <h1 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Profil') }}
        </h1>
    </x-slot>

    <div class="py-4">
        <div class="min-w-0 max-w-3xl mx-auto px-4 sm:px-6 space-y-6 [overflow-wrap:anywhere]">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="min-w-0">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="min-w-0">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            <p class="text-sm text-gray-600">A fiók inaktiválását a rendszergazdától kérheted.</p>
        </div>
    </div>
</x-app-layout>
