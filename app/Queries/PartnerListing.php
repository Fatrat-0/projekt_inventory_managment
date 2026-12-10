<?php

namespace App\Queries;

use App\Support\ListingSort;

use App\Models\Partner;
use App\Support\{ListingText, PartnerContact};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PartnerListing
{
    public const SORTS = ['name' => 'Név / Cégnév', 'type' => 'Típus', 'email' => 'E-mail', 'phone' => 'Telefon'];
    public const CONTACTS = ['complete' => 'E-mail és telefon is megadva', 'missing' => 'E-mail vagy telefon hiányzik'];
    public const STATUSES = ['active' => 'Aktív partnerek', 'archived' => 'Archivált partnerek', 'all' => 'Összes állapot'];
    public array $filters;

    public function __construct(Request $request)
    {
        $restricted = \App\Support\BusinessReadAccess::current() && !\App\Support\BusinessReadAccess::current()->contacts();
        abort_if($restricted && ($request->filled('contact') || in_array($request->input('sort_by'), ['email','phone'], true) || in_array($request->input('then_by'), ['email','phone'], true)), 403, 'A kapcsolattartói címtárhoz vezetői jogosultság szükséges.');
        $data = $request->validate([
            'search' => 'nullable|string|max:200',
            'partner_id' => 'nullable|integer|exists:partners,id',
            'status' => ['nullable', Rule::in(array_keys(self::STATUSES))],
            'type' => ['nullable', Rule::in(array_keys(Partner::TYPES))],
            'contact' => ['nullable', Rule::in(array_keys(self::CONTACTS))],
            ...ListingSort::rules(self::SORTS),
            'per_page' => ['nullable', 'integer', Rule::in([15,25,50,100])],
            'page' => 'nullable|integer|min:1',
        ]);
        $this->filters = ListingSort::normalize([
            'search' => trim($data['search'] ?? ''), 'partner_id' => $data['partner_id'] ?? '',
            'type' => $data['type'] ?? '', 'contact' => $data['contact'] ?? '',
            'status' => $data['status'] ?? 'active',
            'per_page' => (int) ($data['per_page'] ?? 15),
        ] + array_intersect_key($data, array_flip(['sort_by', 'sort_dir', 'then_by', 'then_dir'])), self::SORTS, 'name', 'asc');
    }

    public function baseQuery()
    {
        $query = Partner::query();
        if (\App\Support\BusinessReadAccess::current() && !\App\Support\BusinessReadAccess::current()->contacts()) $query->select('id','name','type','archived_at','created_at','updated_at');
        if ($this->filters['status'] === 'active') $query->whereNull('archived_at');
        if ($this->filters['status'] === 'archived') $query->whereNotNull('archived_at');
        return $query;
    }

    public function query(bool $suggestions = false)
    {
        $f = $this->filters;
        $query = $this->baseQuery();
        if ($f['partner_id'] !== '') $query->whereKey($f['partner_id']);
        if ($f['type'] !== '') $query->whereIn('type', $f['type'] === 'both' ? ['both'] : [$f['type'], 'both']);
        $connection = $query->getConnection();
        if ($f['contact'] !== '') {
            [$emailPresent, $emailBindings] = PartnerContact::presentSql('email', $connection);
            [$phonePresent, $phoneBindings] = PartnerContact::presentSql('phone', $connection);
            $condition = $f['contact'] === 'complete'
                ? "($emailPresent) AND ($phonePresent)" : "(NOT ($emailPresent) OR NOT ($phonePresent))";
            $query->whereRaw($condition, [...$emailBindings, ...$phoneBindings]);
        }
        foreach (preg_split('/\s+/u', $f['search'], -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(function ($q) use ($word) {
                ListingText::contains($q, 'name', $word);
                foreach ((\App\Support\BusinessReadAccess::current()?->contacts() ?? true) ? ['email', 'phone', 'contact_name', 'city'] : [] as $column) ListingText::contains($q, $column, $word, 'or');
            });
        }
        if ($suggestions) return $query->orderBy('name')->orderBy('id');
        foreach (ListingSort::levels($this->filters, self::SORTS, 'name', 'asc') as ['field' => $field, 'direction' => $direction]) {
            if ($field === 'type') {
                $query->orderByRaw("CASE type WHEN 'supplier' THEN 0 WHEN 'customer' THEN 1 ELSE 2 END ".$direction);
                continue;
            }
            if (in_array($field, ['email', 'phone'], true)) {
                [$present, $bindings] = PartnerContact::presentSql($field, $connection);
                $query->orderByRaw("CASE WHEN $present THEN 0 ELSE 1 END", $bindings);
            }
            $query->orderBy($field, $direction);
        }

        return $query->orderBy('id');
    }
}
