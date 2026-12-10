<?php

namespace App\Http\Controllers;

use App\Models\{User, Warehouse, WarehouseMembership};
use App\Support\{BusinessReadAccess, InventoryReadSnapshot, ListingText};
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** A warehouse-local read contract; not a user-management endpoint. */
final class WarehouseCoworkerController extends Controller
{
    public function __invoke(Request $request, Warehouse $warehouse)
    {
        $access = BusinessReadAccess::current();
        abort_unless($access->coworkers((int)$warehouse->getKey()), 403, 'A munkatársak névsorához raktárvezetői szerepkör és helyi felügyelet szükséges.');
        $filters = $request->validate(['search'=>'nullable|string|max:200', 'role'=>'nullable|in:'.implode(',',array_keys(WarehouseMembership::ROLES)),
            'state'=>'nullable|in:usable,unusable', 'page'=>'nullable|integer|min:1|max:2147483647'], [
            'search.*'=>'A névkeresés legfeljebb 200 karakter lehet.', 'role.*'=>'Válassz érvényes helyi szerepkört.',
            'state.*'=>'Válassz használható vagy nem használható hozzáférést.', 'page.*'=>'Adj meg érvényes oldalszámot.',
        ]);
        return InventoryReadSnapshot::run(function () use ($request, $warehouse, $filters) {
            // Only explicit non-admin memberships with canonical roles count. All counters use this same scope.
            $base = User::whereIn('role',['manager','worker'])->whereHas('warehouseMemberships', fn($q)=>$q
                ->where('warehouse_id',$warehouse->getKey())->whereHas('roleAssignments',fn($r)=>$r->whereIn('role',array_keys(WarehouseMembership::ROLES))));
            $usable = fn($q) => $q->whereNull('deactivated_at')->where('password_change_required',false);
            $totals = ['assigned'=>(clone $base)->count(), 'usable'=>$usable(clone $base)->count(),
                'supervisors'=>$usable(clone $base)->whereHas('warehouseMemberships',fn($q)=>$q->where('warehouse_id',$warehouse->getKey())->withCapability('supervise'))->count()];
            $query = clone $base;
            foreach (preg_split('/\s+/u',trim($filters['search']??''),-1,PREG_SPLIT_NO_EMPTY) as $word) ListingText::contains($query,'name',$word);
            if ($filters['role']??'') $query->whereHas('warehouseMemberships',fn($q)=>$q->where('warehouse_id',$warehouse->getKey())->whereHas('roleAssignments',fn($r)=>$r->where('role',$filters['role'])));
            if (($filters['state']??'')==='usable') $usable($query);
            if (($filters['state']??'')==='unusable') $query->where(fn($q)=>$q->whereNotNull('deactivated_at')->orWhere('password_change_required',true));
            $total = (clone $query)->count();
            $page = min($request->integer('page',1),max(1,(int)ceil($total/15)));
            $rows = $query->select('id','name','role','deactivated_at','password_change_required')->with(['warehouseMemberships'=>fn($q)=>$q
                ->where('warehouse_id',$warehouse->getKey())->with(['roleAssignments'=>fn($r)=>$r->whereIn('role',array_keys(WarehouseMembership::ROLES))])])
                ->orderBy('name')->orderBy('id')->forPage($page,15)->get()->map(function(User $user) {
                    $roles = $user->warehouseMemberships->flatMap(fn($m)=>$m->roleAssignments->pluck('role'))->unique()->all();
                    $usable = $user->isActive() && !$user->password_change_required;
                    return ['name'=>$user->name, 'global_role'=>User::ROLES[$user->role], 'local_roles'=>array_values(array_map(fn($r)=>WarehouseMembership::ROLES[$r],$roles)),
                        'usable'=>$usable, 'state'=>$usable?'Használható':'Nem használható',
                        'capabilities'=>$usable ? array_values(array_map(fn($cap)=>$cap['label'],array_filter(WarehouseMembership::CAPABILITIES,fn($cap)=>array_intersect($roles,$cap['roles'])!==[]))) : []];
                });
            $members = new LengthAwarePaginator($rows,$total,15,$page,['path'=>$request->url(),'query'=>$request->except('page')]);
            if ($request->expectsJson()) return response()->json(['warehouse'=>['name'=>$warehouse->warehouse_name], 'totals'=>$totals, 'members'=>$members]);
            return response()->view('warehouses.coworkers', compact('warehouse','filters','totals','members'));
        });
    }
}
