@switch($field)
@case('members')
@case('permissions')
    @php
        $parts=$field==='members'?['active_members'=>'Aktív tagok','inactive_members'=>'Inaktív fiókok tagságai']:['supervise'=>'Felügyelet','request'=>'Igénylés','pick'=>'Kitárolás','receive'=>'Átvétel','operate'=>'Belső áthelyezés'];
    @endphp
    <dl class="grid min-w-0 gap-x-3 gap-y-1 {{ $field==='permissions'?'grid-cols-2':'' }}">@foreach($parts as $part=>$label)<div class="flex min-w-0 items-baseline justify-between gap-2"><dt class="min-w-0 text-xs text-gray-500">{{ $label }}</dt><dd data-access-value="{{ $part }}">@include('users.access-field',['field'=>$part])</dd></div>@endforeach</dl>
@break
@case('name')<a href="{{ route('warehouses.show',$item['id']) }}" class="break-words font-semibold text-indigo-700 underline">{{ $item['name'] }}</a>
@break
@case('status')<span class="rounded px-2 py-1 text-xs {{ $item['status']==='covered'?'bg-gray-50 text-gray-700':'bg-amber-50 text-amber-900' }}">{{ ['no_active'=>'Aktív helyi tag nélkül','no_usable'=>'Használható helyi jog nélkül','no_supervisor'=>'Helyi felügyelő nélkül','covered'=>'Helyi felügyelő elérhető'][$item['status']] }}</span>
@break
@case('actions')<a href="{{ route('users.index',['warehouse'=>$item['id']]) }}" class="inline-flex min-h-11 items-center text-xs text-indigo-700 underline">Raktárhoz rendelt fiókok</a>
@break
@case('details')
<button type="button" @click="toggle()" :aria-expanded="expanded" aria-controls="{{ $detailId }}" aria-label="Raktári részletek: {{ $item['name'] }}" class="inline-flex min-h-11 items-center gap-1 rounded px-2 text-sm text-indigo-700 hover:bg-indigo-50 focus-visible:ring-2 focus-visible:ring-indigo-600"><span x-text="expanded?'Bezárás':'Részletek'">Részletek</span><x-icon name="chevron-down" class="h-4 w-4" /></button>
@break
@default
@php
    $params=['warehouse'=>$item['id']];
    if($field==='active_members')$params['state']='assigned';
    elseif($field==='inactive_members')$params['state']='inactive_staff';
    else $params['capability']=$field==='usable_members'?'request':$field;
@endphp
<a href="{{ route('users.index',$params) }}" class="inline-flex min-h-9 items-center rounded tabular-nums hover:underline focus-visible:ring-2 focus-visible:ring-indigo-600 {{ $item[$field]>0?'text-gray-900 font-medium':'text-gray-500' }}">{{ $item[$field] }}</a>
@endswitch
