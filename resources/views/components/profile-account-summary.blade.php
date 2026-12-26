@props(['user'])
@php($initials = collect(preg_split('/\s+/u', trim($user->name)))->filter()->take(2)->map(fn($part) => mb_strtoupper(mb_substr($part,0,1)))->implode(''))
<aside class="profile-card" aria-labelledby="profile-account-title" data-profile-account>
    <h2 id="profile-account-title" class="profile-heading"><x-icon name="user" />Fiók áttekintése</h2>
    <div class="mb-6 flex items-center gap-3">
        <span aria-hidden="true" class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-lg font-semibold text-indigo-700">{{ $initials }}</span>
        <p class="min-w-0 font-semibold text-gray-900" data-profile-saved-name>{{ $user->name }}</p>
    </div>
    <dl class="space-y-4 text-sm">
        <div><dt class="text-gray-500">Globális szerepkör</dt><dd class="mt-1" data-profile-role>@include('users.role-badge')</dd></div>
        <div><dt class="text-gray-500">Fiókállapot</dt><dd class="mt-1"><span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ \App\Support\AccountState::usable($user) ? 'bg-green-50 text-green-800' : 'bg-amber-50 text-amber-900' }}" data-profile-account-state>{{ \App\Support\AccountState::label($user) }}</span></dd></div>
        <div><dt class="text-gray-500">Jelenlegi e-mail-cím</dt><dd class="mt-1 break-all" data-profile-saved-email>{{ $user->email }}</dd></div>
        <div><dt class="text-gray-500">E-mail-hitelesítés</dt><dd class="mt-1"><span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $user->hasVerifiedEmail() ? 'bg-green-50 text-green-800' : 'bg-amber-50 text-amber-900' }}" data-profile-email-state>{{ $user->hasVerifiedEmail() ? 'Hitelesítve' : 'Nincs hitelesítve' }}</span></dd></div>
        <div><dt class="text-gray-500">Kétlépcsős hitelesítés</dt><dd class="mt-1"><span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ \App\Support\MfaState::active($user) && !$user->mfa_recovery_required ? 'bg-green-50 text-green-800' : (\App\Support\MfaState::needed($user) ? 'bg-amber-50 text-amber-900' : 'bg-gray-100 text-gray-700') }}" data-profile-mfa-state>{{ \App\Support\MfaState::label($user) }}</span></dd></div>
    </dl>
    <section class="mt-5 border-t border-gray-200 pt-4" aria-labelledby="profile-inactivation-title" data-profile-inactivation>
        <h3 id="profile-inactivation-title" class="mb-2 flex items-center gap-2 text-sm font-semibold text-gray-900"><x-icon name="info" />Fiók inaktiválása</h3>
        <p class="text-sm text-gray-600">A fiók inaktiválását a rendszergazdától kérheted.</p>
    </section>
</aside>
