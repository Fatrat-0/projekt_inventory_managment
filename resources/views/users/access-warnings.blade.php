@php
    $warnings=[];
    $summary=$overview['summary'];
    if($summary['usable_admins']<2)$warnings[]=['key'=>'single-admin','title'=>$summary['usable_admins']===0?'Nincs használható adminfiók':'Egyetlen használható adminfiók','count'=>$summary['usable_admins'],'text'=>$summary['usable_admins']===0?'A fiókhelyreállítás ellenőrzése szükséges.':'A meglévő védelem aktív; ez figyelmeztetés, nem hibás rendszerállapot.','url'=>route('users.index',['state'=>'usable_admin'])];
    foreach(['unassigned_staff'=>['Aktív munkatárs tagság nélkül','Ez lehet szándékos korlátozás; a közös nézetek és a helyi műveletek eltérő hozzáférést igényelnek.','unassigned'],'unusable_staff'=>['Tárolt tagság, használható helyi jog nélkül','Első jelszóbeállítás vagy hiányzó helyi szerepkör ellenőrizendő.','unusable'],'retained_accounts'=>['Inaktív fiók megőrzött tagsággal','Ez nem aktív hozzáférés, és lehet szándékos.','retained']] as $key=>[$title,$text,$state])if($summary[$key]>0)$warnings[]=['key'=>$key,'title'=>$title,'count'=>$summary[$key],'text'=>$text,'url'=>route('users.index',['state'=>$state])];
    foreach(['no_active'=>['Raktár aktív helyi munkatárs nélkül','A globális adminisztrátori ellátás továbbra is lehetséges.'],'no_usable'=>['Aktív helyi tag, használható jog nélkül','A tárolt hozzárendelés még nem használható műveleti jogosultság.'],'no_supervisor'=>['Raktár használható helyi felügyelő nélkül','Globális adminisztrátor továbbra is kezelheti.']] as $key=>[$title,$text])if($overview['warnings'][$key]>0)$warnings[]=['key'=>$key,'title'=>$title,'count'=>$overview['warnings'][$key],'text'=>$text,'url'=>route('users.access-overview',array_replace($filters,['condition'=>$key,'search'=>null,'capability'=>null,'page'=>null])).'#access-warehouse-list'];
@endphp
<section aria-label="Figyelmet igénylő hozzáférések" class="min-w-0 space-y-2">
    <h2 class="flex items-center gap-2 text-sm font-semibold"><x-icon name="warning" class="h-4 w-4 text-amber-700" />Figyelmet igénylő hozzáférések</h2>
    <ul class="divide-y divide-gray-200 rounded-lg border border-gray-200 bg-white px-3">
    @forelse($warnings as $warning)
        <li class="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1 py-2"><a data-access-warning="{{ $warning['key'] }}" href="{{ $warning['url'] }}" class="min-w-0 rounded text-sm font-medium hover:underline focus-visible:ring-2 focus-visible:ring-indigo-600"><span class="mr-1 tabular-nums {{ $warning['key']==='single-admin' && $warning['count']===0?'text-red-700':'text-amber-800' }}">{{ $warning['count'] }}</span>{{ $warning['title'] }}</a><span class="min-w-0 text-xs text-gray-500">{{ $warning['text'] }}</span></li>
    @empty
        <li data-access-warning-empty role="status" class="py-3 text-sm text-gray-600">Nincs külön figyelmet igénylő hozzáférési állapot.</li>
    @endforelse
    </ul>
    <p class="text-xs text-gray-500">A raktárakat globális adminisztrátor helyi munkatárs nélkül is kezelheti. A figyelmeztetések átfedhetnek, ezért nem adjuk össze őket.</p>
</section>
