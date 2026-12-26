@props(['factor' => true, 'prefix' => 'mfa', 'errorBag' => 'default'])
<div><x-input-label :for="$prefix.'-password'" value="Jelenlegi jelszó" required />
    <x-password-input :id="$prefix.'-password'" name="current_password" :$errorBag autocomplete="current-password" required class="mt-1 block w-full" />
    <x-input-error :messages="$errors->getBag($errorBag)->get('current_password')" />
</div>
@if($factor)
    <x-mfa-code-mode :prefix="$prefix.'-factor'" name="factor" :$errorBag :initial="(bool) old('recovery', false)" />
@endif
