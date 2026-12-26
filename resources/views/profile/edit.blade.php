<x-profile-layout title="Személyes adatok">
    <x-auth-session-status :status="in_array(session('status'), ['profile-updated','verification-link-sent'], true) ? null : session('status')" />
    <div class="profile-columns profile-personal-columns" data-profile-columns>
        <div class="profile-card space-y-5" data-profile-form>
            @if($pendingEmail ?? null)
                <section class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm">
                    <h2 class="font-semibold">Függő e-mail-csere</h2>
                    <p class="break-all">Igazolásra vár: {{ $pendingEmail }}. Addig a jelenlegi e-mail-címeddel léphetsz be.</p>
                    @if(($emailDelivery ?? null) === 'failed')
                        <p>A levél átadása sikertelen. Az újraküldéshez add meg ismét az új címet és a jelenlegi jelszavadat a profilűrlapon.</p>
                    @endif
                    <form method="POST" action="{{ route('profile.email.cancel') }}">@csrf<button class="underline text-indigo-700 mt-2">E-mail-csere visszavonása</button></form>
                </section>
            @endif
                    @include('profile.partials.update-profile-information-form')
        </div>
        <x-profile-account-summary :$user />
    </div>
</x-profile-layout>
