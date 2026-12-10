
<div class="app-page min-w-0 space-y-4 py-4" data-role-overview x-data="roleCatalog(@js($catalog))" @pageshow.window="if(@js($administrative) && $event.persisted) window.location.reload()">
    <x-page-toolbar :title="$administrative ? 'Szerepkörök' : 'Szerepkörök és jogosultságok'" />
    @unless($administrative) @include('users.own-access') @endunless
    <p class="text-sm text-gray-600">Válassz szerepkört, és nézd meg, milyen feladatokra használható. A szerepkörök itt nem módosíthatók.</p>
    <div class="flex min-w-0 flex-wrap items-center justify-between gap-3">
    <div role="tablist" aria-label="Szerepkörök hatóköre" class="inline-flex max-w-full flex-wrap gap-1 rounded-lg bg-gray-200/60 p-1">
        @foreach(['global'=>'Globális szerepkörök','local'=>'Helyi szerepkörök'] as $mode=>$label)
        <button type="button" role="tab" x-ref="{{ $mode }}Tab" id="catalog-{{ $mode }}-tab" aria-controls="catalog-{{ $mode }}-panel" :aria-selected="scope===@js($mode)" :tabindex="scope===@js($mode)?0:-1" @click="setScope(@js($mode))" @keydown.arrow-right.prevent="setScope(scope==='global'?'local':'global',true)" @keydown.arrow-left.prevent="setScope(scope==='global'?'local':'global',true)" @keydown.home.prevent="setScope('global',true)" @keydown.end.prevent="setScope('local',true)" class="min-h-11 rounded-md px-3 text-sm font-medium focus-visible:ring-2 focus-visible:ring-indigo-600" :class="scope===@js($mode)?'bg-white text-gray-900 shadow-sm':'text-gray-600 hover:bg-white/60'">{{ $label }}</button>
        @endforeach
    </div>
        <button type="button" data-role-compare @click="toggleCompare()" :aria-expanded="compare" aria-controls="role-comparison" class="inline-flex min-h-11 min-w-0 max-w-full items-center gap-2 rounded-md border border-gray-300 bg-white px-3 text-left text-sm font-medium text-gray-700 hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-indigo-600"><x-icon name="list" class="h-4 w-4 shrink-0" /><span class="min-w-0 [overflow-wrap:anywhere]">Szerepkörök összehasonlítása</span><x-icon name="chevron-down" class="h-4 w-4 shrink-0" /></button>
    </div>
    <div id="role-comparison" x-cloak x-show="compare" class="min-w-0"><div x-show="scope==='global'">@include('users.roles-comparison')</div><section x-show="scope==='local'" aria-label="Helyi szerepkörök összehasonlítása" class="min-w-0 rounded-lg border border-gray-200 bg-white p-4"><h2 class="mb-3 font-semibold">Helyi szerepkörök összehasonlítása</h2>@include('users.roles-local-comparison')</section></div>
    <section id="catalog-global-panel" role="tabpanel" aria-labelledby="catalog-global-tab" x-show="scope==='global'" x-cloak class="min-w-0 space-y-4">
        <p class="text-sm text-gray-600">A globális szerepkör a rendszer egészére vonatkozik. A raktárvezető nem automatikusan helyi felügyelő.</p>
        <div aria-label="Globális szerepkör választása" class="grid min-w-0 gap-3 lg:grid-cols-3">
        @foreach(['admin','manager','worker'] as $role)
            @php($count=$administrative ? $counts->get($role) : null)
            <button type="button" data-role-card="{{ $role }}" :aria-pressed="globalRole===@js($role)" @click="select(@js($role))" class="min-w-0 rounded-lg border bg-white p-4 text-left focus-visible:ring-2 focus-visible:ring-indigo-600" :class="globalRole===@js($role)?'border-indigo-500 ring-1 ring-indigo-500':'border-gray-200 hover:border-gray-400'">
                <span style="color:{{ \App\Support\RoleReference::COLORS[$role] }}"><x-icon :name="$role==='admin'?'shield':($role==='manager'?'users':'box')" class="mb-2 h-6 w-6" /></span>
                <span class="block font-semibold">{{ \App\Models\User::ROLES[$role] }}</span>
                @if($administrative)<span class="mt-3 block text-2xl font-semibold tabular-nums" style="color:{{ \App\Support\RoleReference::COLORS[$role] }}">{{ (int)($count?->total ?? 0) }} <span class="text-sm font-normal">fiók</span></span>
                <span class="mt-1 block text-xs text-gray-500">{{ (int)($count?->active ?? 0) }} aktív · {{ (int)($count?->inactive ?? 0) }} inaktív</span>@endif
                <span class="mt-2 block text-sm text-gray-600">{{ \App\Models\User::ROLE_DESCRIPTIONS[$role] }}</span>
                <span class="mt-2 block text-xs font-medium text-indigo-700" x-show="globalRole===@js($role)">Kiválasztva</span>
            </button>
        @endforeach
        </div>
        @foreach(['admin','manager','worker'] as $role)
        <section data-global-role-details="{{ $role }}" x-show="globalRole===@js($role)" x-cloak class="min-w-0 space-y-4 rounded-lg border border-gray-200 bg-white p-4 sm:p-5">
            <header data-role-detail-header class="space-y-2">
                <h2 class="text-lg font-semibold">{{ \App\Models\User::ROLES[$role] }}</h2>
            @php($count=$administrative ? $counts->get($role) : null)
            @if($administrative)<div class="flex flex-wrap gap-x-4 gap-y-1 text-sm">@foreach(['total'=>'Hozzárendelt felhasználók','active'=>'Aktív fiókok','inactive'=>'Inaktív fiókok'] as $key=>$label)<a data-role-count="{{ $key }}" href="{{ route('users.index',['role'=>$role,'state'=>$key==='total'?null:$key]) }}" class="inline-flex min-h-11 items-center gap-1 rounded text-indigo-700 underline focus-visible:ring-2 focus-visible:ring-indigo-600">{{ $label }} ({{ (int)($count?->$key ?? 0) }})</a>@endforeach</div>@endif
            </header>
            @include('users.role-summary')
            <p class="text-xs text-gray-600">Minden feladathoz aktív fiók, beállított saját jelszó és megfelelő üzleti állapot szükséges. Az adminisztrátori hozzáférés sem kerüli meg a készlet- és kapacitásvédelmeket.</p>
            @foreach(['allowed'=>'Engedélyezett funkciók','conditional'=>'Raktári jogosultságtól függő funkciók','denied'=>'Nem engedélyezett funkciók'] as $state=>$stateLabel)
                @php($matches=collect($groups)->map(fn($group)=>$group+['selectedRows'=>array_values(array_filter($group['rows'],fn($row)=>$row['states'][$role]['state']===$state))])->filter(fn($group)=>count($group['selectedRows'])>0))
                @if($matches->isNotEmpty())
                <section class="space-y-2"><h3 class="flex items-center gap-2 text-sm font-semibold {{ $state==='allowed'?'text-green-700':($state==='conditional'?'text-amber-900':'text-gray-600') }}"><x-icon :name="$state==='allowed'?'check-circle':($state==='conditional'?'info':'close')" class="h-4 w-4" />{{ $stateLabel }}</h3>
                @foreach($matches as $group)
                    <details data-role-function-group class="rounded-md border border-gray-100 px-3"><summary class="cursor-pointer py-3 text-sm"><span class="font-medium">{{ $group['title'] }}</span><span class="ml-1 text-xs text-gray-500">· {{ count($group['selectedRows']) }} művelet</span><span class="mt-1 block text-xs text-gray-600">{{ $group['selectedRows'][0]['label'] }}{{ count($group['selectedRows'])>1?' és további feladatok':'' }}</span></summary>
                    <ul class="space-y-3 border-t border-gray-100 py-3 text-sm">@foreach($group['selectedRows'] as $row)<li data-role-detail-rule="{{ $row['id'] }}"><p class="font-medium">{{ $row['label'] }}</p>@if($row['states'][$role]['condition'])<p class="mt-1 text-xs text-gray-600">{{ $row['states'][$role]['condition'] }}</p>@endif @if($row['note'] && $row['note']!==$row['states'][$role]['condition'])<p class="mt-1 text-xs text-gray-600">{{ $row['note'] }}</p>@endif</li>@endforeach</ul></details>
                @endforeach
                </section>
                @endif
            @endforeach

            @if((int)($count?->pending ?? 0)>0)<p class="text-xs text-amber-900">{{ (int)$count->pending }} aktív fiók saját jelszó beállítására vár; a hozzáférése még nem használható.</p>@endif
        </section>
        @endforeach
    </section>
    <section id="catalog-local-panel" role="tabpanel" aria-labelledby="catalog-local-tab" x-show="scope==='local'" x-cloak class="min-w-0 space-y-4">
        <p class="text-sm text-gray-600">A helyi szerepkör csak a hozzá rendelt raktárban érvényes. Egy munkatárs több helyi szerepkört is kaphat; ezek képességei egyesülnek.</p>
        <div aria-label="Helyi szerepkör választása" class="grid min-w-0 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach(\App\Models\WarehouseMembership::ROLES as $role=>$label)
            <button type="button" data-local-role-card="{{ $role }}" :aria-pressed="localRole===@js($role)" @click="select(@js($role))" class="min-w-0 rounded-lg border bg-white p-4 text-left focus-visible:ring-2 focus-visible:ring-indigo-600" :class="localRole===@js($role)?'border-indigo-500 ring-1 ring-indigo-500':'border-gray-200 hover:border-gray-400'"><x-icon :name="$role==='supervisor'?'shield':($role==='receiving_operator'?'tray-in':($role==='dispatch_operator'?'tray-out':'tasks'))" class="mb-2 h-6 w-6 text-indigo-600" /><span class="block font-semibold">{{ $label }}</span><span class="mt-2 block text-sm text-gray-600">{{ \App\Models\WarehouseMembership::ROLE_DESCRIPTIONS[$role] }}</span><span x-show="localRole===@js($role)" class="mt-2 block text-xs font-medium text-indigo-700">Kiválasztva</span></button>
        @endforeach
        </div>
        @foreach(\App\Models\WarehouseMembership::ROLES as $role=>$label)
        <section data-local-role-details="{{ $role }}" x-show="localRole===@js($role)" class="space-y-3 rounded-lg border border-gray-200 bg-white p-4 sm:p-5"><h2 class="text-lg font-semibold">{{ $label }}</h2><p class="text-sm text-gray-600">{{ \App\Models\WarehouseMembership::ROLE_DESCRIPTIONS[$role] }}</p>
            <x-permission-legend :local="true" />
            <dl class="grid min-w-0 gap-2 sm:grid-cols-2">@foreach(\App\Models\WarehouseMembership::CAPABILITIES as $key=>$cap)
                @php($allowed=in_array($role,$cap['roles'],true))
                <div data-local-role-capability="{{ $key }}" data-allowed="{{ $allowed?'true':'false' }}" class="flex min-w-0 items-center justify-between gap-3 rounded-md bg-gray-50 px-3 py-2">
                    <dt class="text-sm font-medium">{{ ['request'=>'Igénylés','pick'=>'Kitárolás','receive'=>'Átvétel','operate'=>'Belső áthelyezés','supervise'=>'Felügyelet'][$key] }}</dt>
                    <dd class="flex"><x-permission-mark :state="$allowed?'allowed':'denied'" :label="$allowed?'Engedélyezett':'Nem biztosítja'" /></dd>
                </div>
            @endforeach</dl>
            <p class="text-xs text-gray-600">Más hozzárendelt szerepkör biztosíthatja a hiányzó képességet; a szerepkörök jogosultságai egyesülnek.</p>
            <p class="text-xs text-gray-600">Használatához aktív fiók, beállított saját jelszó és az adott raktárhoz mentett hozzárendelés kell. A készlet- és állapotfeltételeket minden műveletnél ellenőrzi a rendszer.</p>
            @if($administrative)<a data-local-role-users href="{{ route('users.index',['local_role'=>$role]) }}" class="inline-flex min-h-11 items-center text-sm text-indigo-700 underline">Hozzárendelt munkatársak megtekintése</a>@endif
        </section>
        @endforeach
    </section>

</div>

