    @php($matrixState=collect($groups)->map(fn($group)=>['key'=>$group['key'],'rows'=>collect($group['rows'])->map(fn($row)=>['text'=>$row['label'].' '.$row['note'].' '.implode(' ',array_column($row['states'],'condition'))])->all()])->all())
    <section id="role-matrix" aria-labelledby="role-matrix-title" x-data="roleMatrix(@js($matrixState))" class="min-w-0 space-y-3">
        <h2 id="role-matrix-title" class="text-lg font-semibold">Globális szerepkörök összehasonlítása <x-context-help label="Jogosultsági jelölések értelmezése" text="Az engedélyezett szerepkör is csak az erőforrás és az üzleti állapot szabályai szerint járhat el. A feltételes jelölés további helyi tagságot vagy rekordhatókört jelent. Ez a mátrix leíró nézet, nem jogosultságszerkesztő." /></h2>
        <p class="text-sm text-gray-600">A jelölések általános lehetőséget mutatnak, nem egy konkrét fiók engedélyeit. Minden műveletnél érvényesek a fiók-, munkamenet-, adat- és üzleti előfeltételek.</p>
        <x-permission-legend />
        <div class="grid min-w-0 gap-3 rounded-lg border border-gray-200 bg-white p-3 sm:grid-cols-2">
            <div class="min-w-0"><label for="role-search" class="text-xs">Funkció vagy művelet keresése</label><input id="role-search" type="search" x-model="query" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm" placeholder="Például kitárolás vagy jóváhagyás…"></div>
            <div class="min-w-0"><label for="role-group" class="text-xs">Funkciócsoport</label><select id="role-group" x-model="group" class="mt-1 min-h-11 w-full rounded-md border-gray-300 text-sm"><option value="">Minden funkciócsoport</option>@foreach($groups as $group)<option value="{{ $group['key'] }}">{{ $group['title'] }}</option>@endforeach</select></div>
            <div class="flex flex-wrap gap-2 sm:col-span-2"><button type="button" @click="all(true)" class="min-h-11 rounded-md border px-3 text-sm hover:bg-gray-50">Összes kibontása</button><button type="button" @click="all(false)" class="min-h-11 rounded-md border px-3 text-sm hover:bg-gray-50">Összes összecsukása</button><span role="status" class="self-center text-xs text-gray-600" x-text="found+' művelet'"></span></div>
        </div>
        <p x-cloak x-show="found===0" role="status" class="rounded-lg border bg-white p-4 text-sm">Nincs a keresésnek megfelelő jogosultsági szabály.</p>
        @foreach($groups as $group)
        <section data-role-group="{{ $group['key'] }}" x-show="visible(@js($group['key']))" class="min-w-0 overflow-hidden rounded-lg border border-gray-200 bg-white">
            <h3><button type="button" @click="toggle(@js($group['key']))" :aria-expanded="isOpen(@js($group['key']))" aria-controls="role-group-{{ $group['key'] }}" class="flex min-h-11 w-full items-center justify-between gap-2 px-4 py-3 text-left font-semibold hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-indigo-600">{{ $group['title'] }}<x-icon name="chevron-down" class="h-4 w-4 shrink-0" /></button></h3>
            <div id="role-group-{{ $group['key'] }}" x-cloak x-show="isOpen(@js($group['key']))" class="overflow-x-auto" tabindex="0" role="region" aria-label="{{ $group['title'] }} jogosultságai">
                <table class="w-full min-w-[36rem] table-fixed text-left text-xs"><thead class="border-y bg-gray-50"><tr><th scope="col" class="p-3" style="width:50%">Funkció vagy művelet</th>@foreach(['admin','manager','worker'] as $role)<th scope="col" class="p-3 text-center">{{ \App\Models\User::ROLES[$role] }}</th>@endforeach</tr></thead><tbody class="divide-y">
                @foreach($group['rows'] as $row)
                <tr data-role-rule="{{ $row['id'] }}" x-show="matches(@js($row['label'].' '.$row['note'].' '.implode(' ',array_column($row['states'],'condition'))))"><th scope="row" class="max-w-xs p-3 align-top font-medium">{{ $row['label'] }}@if($row['note'])<p class="mt-1 font-normal text-gray-600">{{ $row['note'] }}</p>@endif @foreach(array_unique(array_filter(array_column($row['states'],'condition'))) as $condition) @if($condition!==$row['note'])<p class="mt-1 font-normal text-gray-600">{{ $condition }}</p>@endif @endforeach</th>
                @foreach(['admin','manager','worker'] as $role)
                    @php($state=$row['states'][$role])
                    <td data-role="{{ $role }}" data-permission="{{ $state['state'] }}" class="p-3 text-center align-top"><x-permission-mark :state="$state['state']" :label="$state['label']" /></td>
                @endforeach</tr>
                @endforeach</tbody></table>
            </div>
        </section>
        @endforeach
    </section>
