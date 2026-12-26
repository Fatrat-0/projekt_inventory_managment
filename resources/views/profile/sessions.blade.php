<x-profile-layout title="Munkamenetek és eszközök">
    <div class="min-w-0 space-y-6" data-session-page>
        <x-auth-session-status :status="session('status')" />
        <p class="text-sm text-gray-600">Tekintsd át a fiókodhoz tartozó bejelentkezéseket, és szüntesd meg azokat, amelyeket nem ismersz fel.</p>
        <div class="grid gap-4 md:grid-cols-3" data-session-summary>
            <section class="profile-card"><h2 class="text-sm text-gray-500">Aktív munkamenetek</h2><p class="mt-2 text-3xl font-semibold" data-active-sessions>{{ $active_count }}</p></section>
            <section class="profile-card"><h2 class="text-sm text-gray-500">Jelenlegi munkamenet</h2><p class="mt-2 text-base font-semibold" data-current-method>{{ \App\Support\SessionPresentation::method($current['auth_method']) }}</p></section>
            <section class="profile-card"><h2 class="text-sm text-gray-500">Egyéb munkamenetek</h2><p class="mt-2 text-3xl font-semibold" data-other-sessions>{{ $other_count }}</p></section>
        </div>
        <section class="profile-card space-y-4" aria-labelledby="current-session-title" data-current-session>
            <div class="grid min-w-0 grid-cols-[auto_minmax(0,1fr)] items-start gap-3 sm:grid-cols-[auto_minmax(0,1fr)_auto]" data-session-header>
                <span class="shrink-0 rounded-lg bg-green-50 p-2 text-green-700" aria-hidden="true" data-session-device-icon><x-icon :name="\App\Support\SessionPresentation::icon($current['device_type'])" class="h-6 w-6" /></span>
                <div class="min-w-0 break-words" data-session-device><h2 id="current-session-title" class="text-base font-semibold">{{ $current['browser'] }} · {{ $current['platform'] }}</h2><p class="text-sm text-gray-500">{{ \App\Support\SessionPresentation::device($current['device_type']) }}</p></div>
                <span class="col-start-2 max-w-full justify-self-start rounded-full bg-green-50 px-3 py-1 text-sm font-semibold text-green-800 sm:col-start-3 sm:row-start-1" data-session-badge>Jelenlegi munkamenet</span>
            </div>
            <x-session-metadata :session="$current" />
        </section>
        <section class="profile-card space-y-3" aria-labelledby="session-security-title" data-session-security>
            <h2 id="session-security-title" class="font-semibold">Munkamenet-biztonság</h2>
            <dl class="grid gap-4 sm:grid-cols-2">
                <div><dt class="text-sm text-gray-500">Inaktivitási időkorlát</dt><dd>{{ \App\Support\SessionPresentation::duration($current['timeout']['idle_seconds']) }}</dd></div>
                <div><dt class="text-sm text-gray-500">Maximális munkamenet-élettartam</dt><dd>{{ \App\Support\SessionPresentation::duration($current['timeout']['absolute_seconds']) }}</dd></div>
                <div><dt class="text-sm text-gray-500">Inaktivitás miatti várható lejárat</dt><dd data-security-idle>{{ $current['timeout']['presentation']['idle'] }}</dd></div>
                <div><dt class="text-sm text-gray-500">Munkamenet végső lejárata</dt><dd data-security-absolute>{{ $current['timeout']['presentation']['absolute'] }}</dd></div>
            </dl>
            <div class="border-t border-gray-100 pt-3 [overflow-wrap:anywhere]">
                <h3 class="text-sm font-medium text-gray-600">Tényleges munkamenet-lejárat</h3>
                <p class="mt-1 text-lg font-semibold tabular-nums" data-security-effective>{{ $current['timeout']['presentation']['effective'] }}</p>
                <p class="mt-1 text-sm text-gray-600" data-security-reason>{{ $current['timeout']['presentation']['reason'] }}</p>
            </div>
            <p class="text-sm text-gray-600">A munkamenet aktív használat esetén meghosszabbodik, de a maximális élettartam elérésekor biztonsági okokból ismét be kell jelentkezned. A tényleges lejárat a két határidő közül a korábbi.</p>
        </section>
        <section aria-labelledby="other-sessions-title" class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3"><h2 id="other-sessions-title" class="text-lg font-semibold">Egyéb aktív munkamenetek</h2>
                <a href="{{ route('profile.sessions', ['page'=>$others->currentPage()]) }}" class="inline-flex min-h-11 items-center gap-2 rounded-md border border-gray-300 bg-white px-3 text-sm text-indigo-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600"><x-icon name="refresh" />Lista frissítése</a>
            </div>
            @forelse($others as $session)
                <article class="profile-card space-y-4" data-other-session>
                    <div class="flex min-w-0 flex-col items-start justify-between gap-3 sm:flex-row" data-session-header>
                        <div class="flex w-full min-w-0 flex-1 items-start gap-3"><span class="shrink-0 rounded-lg bg-gray-50 p-2 text-gray-600" aria-hidden="true" data-session-device-icon><x-icon :name="\App\Support\SessionPresentation::icon($session['device_type'])" class="h-6 w-6" /></span>
                            <div class="min-w-0 break-words" data-session-device><h3 class="font-semibold">{{ $session['browser'] }} · {{ $session['platform'] }}</h3><p class="text-sm text-gray-500">{{ \App\Support\SessionPresentation::device($session['device_type']) }}</p></div>
                        </div>
                        <div class="min-w-0 max-w-full sm:shrink-0 [&>div>button]:max-w-full" data-session-action>
                        <x-modal :name="'session-'.$session['id']" native danger validate-before-submit title="Munkamenet megszüntetése" trigger="Munkamenet megszüntetése">
                            <form id="session-revoke-{{ $session['id'] }}" method="POST" action="{{ route('profile.sessions.destroy',$session['id']) }}" @submit="submit($event)" class="space-y-4">@csrf
                                <p class="text-sm text-gray-600">A kiválasztott munkamenet megszűnik. Az adott böngészőben a rendszer további használatához ismét be kell jelentkezni. A művelet biztonsági okokból újrahitelesítést igényel.</p>
                                <div data-session-confirm-summary class="space-y-3 rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm [overflow-wrap:anywhere]">
                                    <div class="flex min-w-0 items-start gap-3"><span class="rounded-lg bg-white p-2 text-gray-600" aria-hidden="true"><x-icon :name="\App\Support\SessionPresentation::icon($session['device_type'])" class="h-6 w-6" /></span><div class="min-w-0"><p class="font-semibold text-gray-900">{{ $session['browser'] }} · {{ $session['platform'] }}</p><p class="text-gray-500">{{ \App\Support\SessionPresentation::device($session['device_type']) }}</p></div></div>
                                    <dl class="grid gap-3 sm:grid-cols-2"><div><dt class="text-gray-500">Maszkolt IP-cím</dt><dd>{{ $session['masked_ip'] ?? 'Nem ismert IP-cím' }}</dd></div><div><dt class="text-gray-500">Utolsó észlelt aktivitás</dt><dd><x-session-time :value="$session['last_seen_at']" /></dd></div></dl>
                                </div>
                                <x-mfa-credentials :prefix="'session-'.$session['id']" :factor="$activeMfa" />
                                @if($activeMfa)<p class="text-xs text-gray-600">Újabb külön művelethez várd meg a következő hitelesítőkódot, vagy használj másik helyreállítási kódot. Több munkamenethez válaszd a tömeges megszüntetést.</p>@endif
                                <p id="session-help-{{ $session['id'] }}" class="text-sm text-gray-600" aria-live="polite" x-text="readinessMessage">Add meg a jelenlegi jelszavadat.</p>
                            </form>
                            <x-slot:actions><button form="session-revoke-{{ $session['id'] }}" type="submit" disabled :disabled="saving || uncertain || !ready" aria-describedby="session-help-{{ $session['id'] }}" class="min-h-11 min-w-0 rounded-md bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 disabled:cursor-not-allowed disabled:opacity-50">Munkamenet megszüntetése</button></x-slot:actions>
                        </x-modal>
                        </div>
                    </div>
                    <x-session-metadata :session="$session" />
                </article>
            @empty
                <div class="rounded-lg border border-gray-200 bg-white p-5" data-session-empty><h3 class="font-semibold">Nincs más aktív munkameneted</h3><p class="mt-1 text-sm text-gray-600">Jelenleg csak ebben a böngészőben van teljesen hitelesített munkameneted.</p></div>
            @endforelse
            @if($others->hasPages())<div class="flex flex-wrap items-center justify-between gap-3 text-sm text-gray-600" data-session-pagination><span>{{ $others->firstItem() }}–{{ $others->lastItem() }} / {{ $others->total() }} munkamenet</span>{{ $others->onEachSide(1)->links('pagination.inventory') }}</div>@endif
        </section>
        <section class="profile-card profile-info space-y-2" aria-labelledby="session-help-title">
            <h2 id="session-help-title" class="font-semibold">Mit mutat ez a lista?</h2>
            <p class="text-sm text-gray-600">Egy munkamenet nem feltétlenül külön fizikai eszköz. A böngésző- és eszközadatok becslések; ugyanazon az eszközön több bejelentkezés is lehet. Az IP-címet adatvédelmi okból maszkoljuk.</p>
            <p class="text-sm text-gray-600">Az aktivitás körülbelül perces pontosságú szerveroldali adat, nem valós idejű jelenlétjelzés. A függő és korlátozott hitelesítések nem szerepelnek az aktív listában.</p>
            <p class="text-sm text-gray-600">Ismeretlen munkamenetet megszüntethetsz. Gyanús hozzáférés esetén <a href="{{ route('profile.password') }}" class="text-indigo-700 underline">módosítsd a jelszavadat</a>, és ellenőrizd a <a href="{{ route('profile.security') }}" class="text-indigo-700 underline">kétlépcsős hitelesítést</a>.</p>
        </section>
        <section class="profile-card profile-danger space-y-4" aria-labelledby="session-danger-title" data-session-danger>
            <div class="space-y-2"><h2 id="session-danger-title" class="flex items-center gap-2 font-semibold text-red-700"><x-icon name="warning" />Veszélyes műveletek</h2>
            <p class="text-sm text-gray-600">Minden egyéb munkamenetedet és folyamatban lévő hitelesítésedet lezárhatod. Ebben a böngészőben bejelentkezve maradsz.</p></div>
            @if($revocable_count>0)
                <x-modal name="sessions-others" native danger validate-before-submit title="Kijelentkezés minden más eszközről" trigger="Kijelentkezés minden más eszközről" :show="$errors->any()">
                    <form id="sessions-others-form" method="POST" action="{{ route('profile.sessions.others') }}" @submit="submit($event)" class="space-y-3">@csrf
                        <p class="text-sm text-gray-600">Minden egyéb munkamenet és folyamatban lévő hitelesítés megszűnik, nem csak az ezen a lapon látható bejelentkezések. A jelenlegi belépés biztonságosan megújul.</p>
                        <x-mfa-credentials prefix="sessions" :factor="$activeMfa" />
                        <x-input-error :messages="$errors->all()" />
                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="confirmed" value="1" required class="mt-1 rounded border-gray-300">Megértettem: minden más munkamenetem és folyamatban lévő hitelesítésem megszűnik.</label>
                        <p id="sessions-submit-help" data-session-readiness class="text-sm text-gray-600" aria-live="polite" x-text="readinessMessage">Töltsd ki a kötelező mezőket, és erősítsd meg a műveletet.</p>
                    </form>
                    <x-slot:actions><button form="sessions-others-form" type="submit" disabled :disabled="saving || uncertain || !ready" aria-describedby="sessions-submit-help" class="min-h-11 min-w-0 rounded-md bg-red-700 px-4 py-2 text-sm font-semibold text-white hover:bg-red-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 disabled:cursor-not-allowed disabled:opacity-50">Minden más munkamenet megszüntetése</button></x-slot:actions>
                </x-modal>
            @else
                <div class="space-y-2"><button type="button" disabled class="min-h-11 rounded-md border border-gray-200 px-4 py-2 text-sm text-gray-400">Kijelentkezés minden más eszközről</button>
                <p class="text-xs text-gray-500">Nincs más megszüntetendő munkamenet vagy folyamatban lévő hitelesítés.</p></div>
            @endif
        </section>
    </div>
</x-profile-layout>
