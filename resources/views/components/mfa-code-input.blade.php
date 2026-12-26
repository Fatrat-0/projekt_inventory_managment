@props(['id', 'name' => 'code', 'label' => 'Hatjegyű hitelesítőkód', 'errorBag' => 'default', 'describedBy' => ''])
<div>
    <x-input-label :for="$id" :value="$label" required />
    <x-text-input :id="$id" :name="$name" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" required
        data-mfa-code :aria-describedby="trim($id.'-error '.$describedBy)" :aria-invalid="$errors->getBag($errorBag)->hasAny([$name,'mfa']) ? 'true' : 'false'" class="mt-1 block w-full font-mono text-lg tracking-[0.3em]" {{ $attributes }} />
    <div x-show="typeof modeChanged === 'undefined' || !modeChanged"><x-input-error :id="$id.'-error'" :messages="$errors->getBag($errorBag)->get($name)" /></div>
</div>
