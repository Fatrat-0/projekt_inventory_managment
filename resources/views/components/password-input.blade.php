@props(['id', 'newPassword' => false, 'errorBag' => 'default'])
@php
    $confirmation = $attributes->get('name') === 'password_confirmation';
    $policy = \App\Support\PasswordPolicy::client();
    $described = trim(($attributes->get('aria-describedby') ?? $id.'-error').(($newPassword || $confirmation) ? ' '.$id.'-requirements' : ''));
@endphp
<div class="min-w-0" data-password-field x-data="passwordField(@js([...$policy, 'newPassword' => (bool) $newPassword, 'confirmation' => $confirmation]))">
    <div class="relative">
        <x-text-input :id="$id" type="password" x-bind:type="visible ? 'text' : 'password'" :aria-describedby="$described ?: null" :aria-invalid="$attributes->get('aria-invalid', $errors->getBag($errorBag)->has($attributes->get('name')) ? 'true' : 'false')" {{ $attributes->except(['aria-describedby','aria-invalid','type','value'])->merge(['class' => 'block w-full pr-12']) }} />
        <button type="button" class="absolute inset-y-0 right-0 inline-flex w-11 items-center justify-center rounded-md text-gray-600 hover:text-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500"
            x-bind:aria-label="(visible ? 'Jelszó elrejtése' : 'Jelszó megjelenítése') + ' · ' + (document.querySelector('label[for=\'{{ $id }}\']')?.textContent.trim() || 'Jelszó')" :aria-pressed="visible" aria-controls="{{ $id }}" @click="toggle()">
            <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path x-show="visible" d="m3 3 18 18"/></svg>
        </button>
    </div>
    @if($newPassword)
        <div id="{{ $id }}-requirements" class="mt-2 space-y-1 text-xs text-gray-600" aria-live="polite" data-password-requirements>
            <div class="password-feedback-slot" data-password-length>
                <span aria-hidden="true" class="invisible password-feedback-reserve" data-reserve="Legalább {{ $policy['min'] }} karaktert adj meg; hosszú jelmondatot is használhatsz."></span>
                <p :class="length > config.max || (requiredError && length < config.min) ? 'text-red-700' : length >= config.max - 100 ? 'text-amber-800' : length >= config.min ? 'text-green-800' : ''" x-text="!length ? 'Legalább ' + config.min + ' karaktert adj meg; hosszú jelmondatot is használhatsz.' : length > config.max ? 'Túl hosszú jelszó: ' + length + ' karakter. Legfeljebb ' + config.max + ' karakter engedélyezett.' : length === config.max ? 'Elérted az ' + config.max + ' karakteres felső határt.' : length >= config.max - 100 ? 'Közel a felső határ: ' + length + ' / ' + config.max + ' karakter.' : (length >= config.min ? '✓ ' : '○ ') + 'Legalább ' + config.min + ' karakter. Jelenleg: ' + length + '.'">Legalább {{ $policy['min'] }} karaktert adj meg; hosszú jelmondatot is használhatsz.</p>
            </div>
            <div class="password-feedback-slot text-red-700" data-password-policy-slot>
                <span aria-hidden="true" class="invisible password-feedback-reserve" data-reserve="Ez a jelszó túl gyakori vagy ismerten gyenge. Válassz másik, egyedi jelszót vagy hosszú jelmondatot."></span>
                <p id="{{ $id }}-policy-error" x-text="requiredError && !length ? 'Add meg az új jelszót.' : length >= config.min && length <= config.max ? policyError : ''" data-password-policy-error></p>
            </div>
            <div data-password-strength :aria-busy="pending">
                <div class="flex gap-1" aria-hidden="true">
                    @for($segment = 1; $segment <= 4; $segment++)
                        <span class="h-1.5 flex-1 rounded-full" :class="score === null || pending || strengthLevel < {{ $segment }} ? 'bg-gray-200' : strengthLevel === 1 ? 'bg-red-600' : strengthLevel === 2 ? 'bg-orange-500' : strengthLevel === 3 ? 'bg-yellow-500' : 'bg-green-600'"></span>
                    @endfor
                </div>
                <div class="password-feedback-slot mt-1">
                    <span aria-hidden="true" class="invisible password-feedback-reserve" data-reserve="Becsült erősség: Számítás folyamatban…"></span>
                    <p title="Tájékoztató becslés, nem biztonsági garancia.">Becsült erősség: <strong x-text="strengthText">Még nincs jelszó</strong><span class="sr-only">. Tájékoztató becslés, nem biztonsági garancia.</span></p>
                </div>
                <div class="password-feedback-slot">
                    <span aria-hidden="true" class="invisible password-feedback-reserve" data-reserve="A becslés az első 100 karakterre vonatkozik."></span>
                    <p x-text="length > 100 && length <= config.max ? 'A becslés az első 100 karakterre vonatkozik.' : strengthUnavailable && length ? 'A szerver mentéskor ellenőrzi a jelszót.' : ''"></p>
                </div>
            </div>
        </div>
    @elseif($confirmation)
        <div id="{{ $id }}-requirements" class="password-feedback-slot mt-2 text-xs" aria-live="polite" data-password-confirmation>
            <span aria-hidden="true" class="invisible password-feedback-reserve" data-reserve="− A két jelszó még nem egyezik."></span>
            <p :class="matches ? 'text-green-800' : 'text-red-700'" x-text="firstEntered && confirmationEntered ? (matches ? '✓ A két jelszó megegyezik.' : '− A két jelszó még nem egyezik.') : requiredError ? 'Erősítsd meg az új jelszót.' : ''"></p>
        </div>
    @endif
</div>
