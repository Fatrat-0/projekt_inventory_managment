@props(['codes' => [], 'dynamic' => false])
<div x-data="mfaCopy()" @mfa-clear.window="if (!$event.detail?.root || $event.detail.root.contains($el)) resetCopy()" class="space-y-4" data-mfa-code-list>
    <p class="text-sm text-gray-600">A tíz kód csak most látható, és mindegyik egyszer használható. A hitelesítő alkalmazás elvesztésekor segítenek. Tárold őket attól elkülönítve, biztonságos helyen; ne oszd meg másokkal. A korábbi kódok érvénytelenek.</p>
    <ol tabindex="-1" aria-label="Tíz egyszer használatos helyreállítási kód" class="grid gap-2" style="grid-template-columns:repeat(auto-fit,minmax(min(100%,18rem),1fr))" data-recovery-list>
        @if($dynamic)
            <template x-for="(code,index) in issuedCodes" :key="index"><li class="rounded-md border border-gray-200 bg-gray-50 px-2 py-3 font-mono text-xs text-gray-900" data-recovery-code x-text="code"></li></template>
        @else
            @foreach($codes as $code)<li class="rounded-md border border-gray-200 bg-gray-50 px-2 py-3 font-mono text-xs text-gray-900" data-recovery-code>{{ $code }}</li>@endforeach
        @endif
    </ol>
    <textarea x-ref="codes" hidden readonly aria-hidden="true" data-mfa-code-source @if($dynamic) :value="issuedCodes.join('\n')" @endif>{{ $dynamic ? '' : implode("\n", $codes) }}</textarea>
    <div class="flex flex-wrap gap-2">
        <x-secondary-button variant="neutral" type="button" @click="copy($refs.codes)" x-bind:disabled="copying"><x-icon name="copy" class="mr-2" />Kódok másolása</x-secondary-button>
        <x-secondary-button variant="neutral" type="button" @click="const url = URL.createObjectURL(new Blob([$refs.codes.value],{type:'text/plain;charset=utf-8'})); const link=document.createElement('a'); link.href=url; link.download='keszletkezelo-helyreallitasi-kodok.txt'; link.click(); setTimeout(() => URL.revokeObjectURL(url),1000)"><x-icon name="tray-in" class="mr-2" />Mentés szövegfájlként</x-secondary-button>
    </div>
    <p role="status" class="text-sm text-gray-600" x-text="notice"></p>
    <a href="{{ route('profile.security') }}" class="inline-flex min-h-11 items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600">Elmentettem a kódokat, tovább a profilhoz</a>
</div>
