<div data-listing-cards>
    @forelse($users as $user)
        <article data-user-id="{{ $user->id }}" class="min-w-0 space-y-3 rounded-lg border border-gray-200 bg-white p-4">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <h2 class="[overflow-wrap:anywhere] font-semibold"><a href="{{ route('users.show', ['user' => $user, 'context' => $context ?: null]) }}" class="text-indigo-700 hover:underline">{{ $user->name }}</a></h2>
                    @include('users.assign-link')
                </div>
                @include('users.actions', ['variant' => 'card'])
            </div>
            <dl class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 text-sm">
                <div><dt class="text-xs text-gray-500">Globális szerepkör</dt><dd>@include('users.role-badge')</dd></div>
                <div><dt class="text-xs text-gray-500">Állapot</dt><dd>@include('users.status')</dd></div>
                <div class="col-span-2" data-listing-column="email" x-show="columnVisible('email')"><dt class="text-xs text-gray-500">E-mail-cím</dt><dd class="break-all text-sm">{{ $user->email }}</dd></div>
                <div class="col-span-2" data-listing-column="memberships_count" x-show="columnVisible('memberships_count')"><dt class="text-xs text-gray-500">Raktári hozzáférés</dt><dd class="[overflow-wrap:anywhere]">@include('users.warehouse-summary')</dd></div>
                <div class="col-span-2" data-listing-column="created_at" x-show="columnVisible('created_at')"><dt class="text-xs text-gray-500">Fiók létrehozása</dt><dd>{{ ($user->created_at ? \App\Support\BusinessTime::format($user->created_at) : null) ?? '–' }}</dd></div>
            </dl>
            @if($onlyUsableAdmin && $user->isUsableAdministrator())
                <p class="border-t border-gray-100 pt-3 text-xs text-gray-600">Az utolsó használható adminisztrátori fiók.</p>
            @elseif($user->password_change_required)
                <p class="border-t border-gray-100 pt-3 text-xs text-gray-600">Saját jelszó beállítására vár.</p>
            @endif
        </article>
    @empty
        <p role="status" class="rounded-lg border border-gray-200 bg-white p-8 text-center text-sm text-gray-600">Nincs a feltételeknek megfelelő fiók.</p>
    @endforelse
</div>
