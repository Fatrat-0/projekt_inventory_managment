@php
    $usable = \App\Support\AccountState::usable($user);
@endphp
<span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium {{ $usable ? 'bg-green-100 text-green-800' : ($user->isActive() ? 'bg-amber-100 text-amber-900' : 'bg-gray-100 text-gray-700') }}">
    {{ \App\Support\AccountState::label($user) }}
</span>
<span class="mt-1 block text-xs text-gray-600">Adminisztratív állapot: @if($user->isActive())<span>Aktív</span>@else Inaktív @endif</span>
@if(!$user->hasVerifiedEmail() && $usable)
    <span class="mt-1 block text-xs text-amber-800">E-mail nincs igazolva · átmeneti hozzáférés</span>
@endif
