@props(['session'])
<dl class="grid min-w-0 gap-x-6 gap-y-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
    <div class="min-w-0"><dt class="text-gray-500">Bejelentkezve</dt><dd class="mt-1 font-medium"><x-session-time :value="$session['login_at']" /></dd></div>
    <div class="min-w-0"><dt class="text-gray-500">Utolsó észlelt aktivitás</dt><dd class="mt-1 font-medium"><x-session-time :value="$session['last_seen_at']" /></dd></div>
    <div class="min-w-0"><dt class="text-gray-500">Maszkolt IP-cím</dt><dd class="mt-1 break-all font-medium">{{ $session['masked_ip'] ?? 'Nem ismert' }}</dd></div>
    <div class="min-w-0"><dt class="text-gray-500">Hitelesítés</dt><dd class="mt-1 font-medium">{{ \App\Support\SessionPresentation::method($session['auth_method']) }}</dd></div>
</dl>
