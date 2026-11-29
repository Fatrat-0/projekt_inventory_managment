@props(['except' => [], 'fields' => [], 'successIndependent' => false])
@php
    $messages = collect($errors->getMessages())->except($except);
@endphp
@if(session('success') && ($successIndependent || !$errors->any()))<div role="status" class="min-w-0 rounded-md border border-green-200 bg-green-50 p-3 text-sm text-green-800 [overflow-wrap:anywhere]">{{ session('success') }}</div>@endif
@if($messages->isNotEmpty())
    <div role="alert" class="min-w-0 rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800 [overflow-wrap:anywhere]">
        @if($fields)<p class="mb-2 font-semibold">Ellenőrizd a megjelölt mezőket.</p>@endif
        <ul class="list-disc pl-4">
            @foreach($messages as $key => $errorsForField)
                @foreach($errorsForField as $error)
                    <li>@if(isset($fields[$key]))<a href="#{{ $fields[$key] }}" class="underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-700">{{ $error }}</a>@else{{ $error }}@endif</li>
                @endforeach
            @endforeach
        </ul>
    </div>
@endif
