@props(['transfer', 'context' => '', 'menu' => false])
@if($transfer->shipmentItem)
    <a @if($menu) role="menuitem" @endif class="{{ $menu ? 'block rounded px-3 py-2 hover:bg-indigo-50 focus:bg-indigo-50' : 'text-indigo-600 hover:underline' }}" href="{{ route('shipments.show', $transfer->shipmentItem->stop->shipment) }}">Szállítmány megnyitása</a>
@elseif($transfer->status === 'pending')
    <div @if(!$menu) class="flex flex-wrap gap-2" @endif>
        @foreach(['complete' => ['Átvétel', 'Az áru ténylegesen megérkezett a célraktárba?'], 'cancel' => ['Visszavonás', 'Az áru visszakerült a forrásraktárba? A visszavonás oda írja jóvá a készletet.']] as $action => [$label, $message])
            @can($action, $transfer)
            <form method="POST" action="{{ route('transfers.'.$action, $transfer) }}" onsubmit="return confirm(@js($message))" x-data="{ submitting: false }" @submit="if (submitting) { $event.preventDefault(); } else if (!$event.defaultPrevented) { submitting = true; }">
                @csrf @method('PATCH')<input type="hidden" name="context" value="{{ $context }}">
                <button :disabled="submitting" @if($menu) role="menuitem" @endif
                    class="rounded-md font-medium disabled:opacity-50 {{ $menu ? 'w-full px-3 py-2 text-left focus:bg-indigo-50' : 'border px-2.5 py-1.5 text-xs' }} {{ $action === 'complete' ? 'border-green-200 text-green-800 hover:bg-green-50' : 'border-red-200 text-red-700 hover:bg-red-50' }}">{{ $label }}</button>
            </form>
            @endcan
        @endforeach
    </div>
@endif
