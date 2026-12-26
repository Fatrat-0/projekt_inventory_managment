@props(['step'])
<ol aria-label="Hitelesítő beállításának lépései" class="my-5 grid grid-cols-3 gap-2 text-xs">
    @foreach(['Azonosítás','Hitelesítő párosítása','Kódok mentése'] as $label)
        <li @if($loop->iteration === $step) aria-current="step" @endif class="min-w-0 border-t-2 pt-2 {{ $loop->iteration <= $step ? 'border-indigo-600 font-semibold text-indigo-700' : 'border-gray-200 text-gray-500' }}">{{ $loop->iteration }}. {{ $label }}</li>
    @endforeach
</ol>
