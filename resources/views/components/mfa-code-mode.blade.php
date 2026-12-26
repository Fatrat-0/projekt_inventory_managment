@props(['prefix', 'name' => 'code', 'initial' => false, 'errorBag' => 'default', 'challenge' => false])
<div x-data="mfaCodeMode(@js((bool) $initial))" @mfa-clear.window="if (!$event.detail?.root || $event.detail.root.contains($el)) { recovery = false; modeChanged = true }" class="space-y-3" data-mfa-mode>
    @if($challenge)
        <h1 class="text-xl font-semibold" x-text="recovery ? 'Bejelentkezés helyreállítási kóddal' : 'Kétlépcsős hitelesítés'">Kétlépcsős hitelesítés</h1>
        <p class="text-sm text-gray-600" x-text="recovery ? 'Add meg az egyik elmentett, egyszer használatos helyreállítási kódot.' : 'A jelszavadat már ellenőriztük. Add meg a hitelesítő alkalmazás hatjegyű kódját.'"></p>
        <div id="mfa-errors" role="alert" x-show="!modeChanged"><x-input-error :messages="$errors->all()" type="error" /></div>
    @endif
    <input type="hidden" name="recovery" :value="recovery ? '1' : '0'" value="{{ $initial ? '1' : '0' }}">
    <div x-show="!recovery">
        <x-mfa-code-input :id="$prefix.'-code'" :$name :$errorBag :described-by="($challenge ? 'mfa-errors ' : '').$prefix.'-help'" x-bind:disabled="recovery" />
    </div>
    <div x-cloak x-show="recovery">
        <x-input-label :for="$prefix.'-recovery'" value="Helyreállítási kód" required />
        <x-text-input :id="$prefix.'-recovery'" :$name type="text" autocomplete="off" pattern="[a-fA-F0-9]{8}(-[a-fA-F0-9]{8}){3}" required disabled x-bind:disabled="!recovery" data-mfa-recovery class="mt-1 w-full font-mono text-xs" :aria-describedby="($challenge ? 'mfa-errors ' : '').$prefix.'-help'" :aria-invalid="$errors->getBag($errorBag)->hasAny([$name,'mfa']) ? 'true' : 'false'" />
        <p class="mt-1 text-xs text-gray-600">Egy korábban elmentett, még fel nem használt helyreállítási kódot adj meg.</p>
    </div>
    <p id="{{ $prefix }}-help" class="text-xs text-gray-600">A már felhasznált kód nem ismételhető meg. Az új kódot a hitelesítő alkalmazás mutatja.</p>
    <button type="button" @click="changeMode()" class="min-h-11 text-left text-sm text-indigo-700 underline" x-text="recovery ? 'Vissza a hitelesítő alkalmazáshoz' : 'Nem férek hozzá a hitelesítő alkalmazásomhoz'">Nem férek hozzá a hitelesítő alkalmazásomhoz</button>
</div>
