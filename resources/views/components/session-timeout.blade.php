@php($timing=request()->attributes->get('session_timing'))
@if($timing && auth()->check() && \App\Support\AccountState::usable(auth()->user()) && \App\Support\MfaState::valid(request(),auth()->user()))
<div x-data="sessionTimeout(@js($timing))" data-session-timeout data-login-url="{{ route('login',absolute:false) }}" data-status-url="{{ route('session-timeout.status',absolute:false) }}" data-activity-url="{{ route('session-timeout.activity',absolute:false) }}"
    x-on:session-timeout-continue="extend()" x-on:session-timeout-ack="acknowledge()" x-on:session-timeout-verify="verify(true)" x-on:session-timeout-logout="prepareLogout($event.detail.event)">
    <aside x-cloak x-show="banner && !dialog?.open" data-timeout-banner role="status" class="mx-2 my-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-gray-900 [overflow-wrap:anywhere]">
        <p x-text="error || banner"></p>
        <div x-show="error || ended || kind==='idle'" class="mt-3 flex flex-wrap gap-3">
            <button type="button" @click="verify(true)" :disabled="busy" class="min-h-11 rounded-md border border-gray-400 bg-white px-3">Állapot ellenőrzése</button>
            <button type="button" x-show="!ended && canRenew" @click="extend()" :disabled="busy || !!error" class="min-h-11 rounded-md bg-indigo-700 px-3 text-white">Inaktivitási idő megújítása</button>
            <a x-show="ended && !stale" href="{{ route('login') }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-700 px-3 text-white">Bejelentkezés</a>
            <a x-show="stale" href="{{ url()->current() }}" class="inline-flex min-h-11 items-center rounded-md bg-indigo-700 px-3 text-white">Oldal frissítése</a>
        </div>
    </aside>
    <aside x-cloak x-show="!error && !ended && absoluteSoon && acknowledged && !dialog?.open" data-timeout-absolute class="mx-2 my-2 flex flex-wrap items-center justify-end gap-2 text-sm text-gray-700">
        <span>Kötelező újrabejelentkezés:</span><strong class="tabular-nums" x-text="absoluteCountdown"></strong>
        <span x-show="idleEarlier">Inaktivitás esetén korábban is lejárhat.</span>
        <button type="button" x-show="canRenew" @click="extend()" :disabled="busy" class="min-h-11 rounded-md border border-gray-300 px-3">Inaktivitási idő megújítása</button>
    </aside>
    <x-modal name="session-timeout-warning" native automatic :dismissible="false" title="Munkamenet-biztonság">
        <div data-timeout-content data-feedback-type="warning" :data-timeout-mode="mode" class="space-y-4">
            <x-icon name="warning" class="h-6 w-6 text-amber-700" /><h3 class="text-lg font-semibold" data-timeout-title x-text="kind==='absolute' ? 'Hamarosan újra be kell jelentkezned' : 'Hamarosan lejár a munkameneted'"></h3>
            <p class="text-sm text-gray-600" x-text="mode==='idle' ? 'Biztonsági okokból a rendszer inaktivitás esetén automatikusan kijelentkeztet. A munkamenet folytatásával tovább használhatod a rendszert.' : mode==='overlap' ? 'A munkameneted hamarosan eléri a maximálisan engedélyezett élettartamot. Kérjük, mentsd el a folyamatban lévő munkádat a kijelentkezés előtt.' : 'A munkameneted eléri a maximálisan engedélyezett élettartamot, ezért a végső határidő már nem hosszabbítható meg. Kérjük, mentsd el a folyamatban lévő munkádat a kijelentkezés előtt.'"></p>
            <div x-show="mode!=='overlap'" class="rounded-lg bg-gray-50 p-4 text-center"><p class="text-sm text-gray-600" x-text="mode==='absolute' ? 'A kötelező újrabejelentkezésig hátralévő idő' : 'A kijelentkezésig hátralévő idő'"></p><strong class="mt-2 block text-4xl tabular-nums" data-timeout-countdown x-text="mode==='absolute' ? absoluteCountdown : countdown"></strong></div>
            <div x-show="mode==='overlap'" class="grid gap-3 sm:grid-cols-2" data-timeout-dual>
                <div class="rounded-lg border border-indigo-200 bg-indigo-50 p-4 text-center"><p class="text-sm text-indigo-900">Inaktivitás miatti lejárat</p><strong class="mt-2 block text-4xl tabular-nums" data-timeout-idle x-text="idleCountdown"></strong><span class="text-xs text-indigo-900">Ez következik be korábban.</span></div>
                <div class="rounded-lg bg-gray-50 p-4 text-center"><p class="text-sm text-gray-600">A kötelező újrabejelentkezésig hátralévő idő</p><strong class="mt-2 block text-4xl tabular-nums" data-timeout-absolute-countdown x-text="absoluteCountdown"></strong></div>
            </div>
            <p x-show="mode==='overlap'" class="text-sm text-amber-800">A munkamenet folytatásával az inaktivitási idő megújul, de a végső határidő nem hosszabbítható meg.</p>
            <p x-show="error" x-text="error" role="alert" data-feedback-type="warning" class="text-sm text-amber-800"></p>
            <button type="button" data-timeout-verify x-show="error" @click="$dispatch('session-timeout-verify')" :disabled="busy" class="min-h-11 rounded-md border border-gray-300 px-3">Állapot ellenőrzése</button>
        </div>
        <x-slot:actions>
                <form method="POST" action="{{ route('logout') }}" @submit="$dispatch('session-timeout-logout', {event:$event})">@csrf<button class="min-h-11 rounded-md border border-gray-300 px-3" type="submit" :disabled="busy">Kijelentkezés</button></form>
                <button type="button" data-timeout-primary data-timeout-kind="absolute" x-show="mode==='absolute'" @click="$dispatch('session-timeout-ack')" :disabled="busy" class="min-h-11 rounded-md bg-indigo-700 px-3 text-white">Vissza a munkához</button>
                <button type="button" data-timeout-primary :data-timeout-kind="mode==='absolute' ? null : mode" x-show="mode!=='absolute' && canRenew" @click="$dispatch('session-timeout-continue')" :disabled="busy || !!error" :aria-label="busy ? 'Folytatás folyamatban…' : 'Munkamenet folytatása'" class="inline-grid min-h-11 min-w-0 max-w-full grid-cols-1 items-center rounded-md bg-indigo-700 px-3 py-2 text-white">
                    <span aria-hidden="true" class="col-start-1 row-start-1 min-w-0 break-words" :class="busy ? 'invisible' : 'visible'">Munkamenet folytatása</span>
                    <span aria-hidden="true" data-timeout-loading class="col-start-1 row-start-1 flex min-w-0 items-center justify-center gap-2" :class="busy ? 'visible' : 'invisible'">
                        <x-icon name="refresh" class="h-4 w-4 shrink-0 animate-spin motion-reduce:animate-none" /><span class="min-w-0 break-words">Folytatás folyamatban…</span>
                    </span>
                </button>
                <span class="sr-only" role="status" x-text="busy ? 'A munkamenet folytatása folyamatban…' : ''"></span>

        </x-slot:actions>
    </x-modal>
</div>
@endif
