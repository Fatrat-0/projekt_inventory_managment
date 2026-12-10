<div class="mb-3"><x-permission-legend :local="true" /></div>
<div class="overflow-x-auto" tabindex="0" role="region" aria-label="Helyi jogosultsági mátrix">
    <table class="w-full min-w-[32rem] table-fixed text-left text-xs">
        <thead class="border-y bg-gray-50"><tr><th scope="col" class="p-3" style="width:30%">Helyi képesség</th>@foreach(\App\Models\WarehouseMembership::ROLES as $label)<th scope="col" class="p-3 text-center">{{ $label }}</th>@endforeach</tr></thead>
        <tbody class="divide-y">@foreach(\App\Models\WarehouseMembership::CAPABILITIES as $key=>$cap)
            @php($capabilityLabel=['request'=>'Igénylés','pick'=>'Kitárolás','receive'=>'Átvétel','operate'=>'Belső áthelyezés','supervise'=>'Felügyelet'][$key])
            <tr data-local-capability="{{ $key }}"><th scope="row" class="p-3"><span class="inline-flex items-center gap-1">{{ $capabilityLabel }}<x-context-help :text="$cap['label']" :label="$capabilityLabel.' részletei'" /></span></th>@foreach(\App\Models\WarehouseMembership::ROLES as $role=>$label)
                @php($allowed=in_array($role,$cap['roles'],true))
                <td data-local-role="{{ $role }}" data-permission="{{ $allowed?'allowed':'denied' }}" class="p-3 text-center"><x-permission-mark :state="$allowed?'allowed':'denied'" :label="$allowed?'Engedélyezett':'Nem biztosítja'" /></td>
            @endforeach</tr>
        @endforeach</tbody>
    </table>
</div>
<p class="mt-3 text-xs text-gray-600">A helyi szerepkör csak a hozzárendelt raktárban érvényes. Több szerepkör jogosultságai egyesülnek; a hiányzó képességet egy másik szerepkör biztosíthatja.</p>
