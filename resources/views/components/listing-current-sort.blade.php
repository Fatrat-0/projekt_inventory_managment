@props(['sorts', 'filters'])
<p x-cloak x-show="viewMode === 'table' && !columnVisible(@js($filters['sort_by']))" class="text-sm text-gray-600">
    Aktív rendezés · {{ $sorts[$filters['sort_by']] }} {{ $filters['sort_dir'] === 'asc' ? '↑' : '↓' }}
</p>
