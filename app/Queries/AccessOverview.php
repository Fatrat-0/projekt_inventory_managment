<?php

namespace App\Queries;

use App\Models\{User,Warehouse,WarehouseMembership};
use App\Services\UserAccess;
use Illuminate\Support\Facades\DB;

/** An administrative read projection of the existing account state and membership capability map. */
final class AccessOverview
{
    public static function hasStoredMembership($query) { return $query->has('warehouseMemberships'); }
    public static function hasUsableMembership($query)
    {
        return $query->where('password_change_required',false)->whereHas('warehouseMemberships',fn($m)=>$m->withCapability('request'));
    }

    public function data(string $accounts='active'): array
    {
        $members=DB::table('warehouse_memberships as m')->join('users as u','u.id','=','m.user_id')
            ->whereIn('u.role',['worker','manager']);
        $roleExists=function(array $roles){$quoted=implode(',',array_map(fn($r)=>"'".$r."'",$roles));return "EXISTS (SELECT 1 FROM warehouse_membership_roles r WHERE r.warehouse_membership_id = m.id AND r.role IN ({$quoted}))";};
        $ready='u.deactivated_at IS NULL AND u.password_change_required = 0';
        $aggregate=(clone $members)->select('m.warehouse_id')
            ->selectRaw('COUNT(DISTINCT CASE WHEN u.deactivated_at IS NULL THEN u.id END) AS active_members')
            ->selectRaw('COUNT(DISTINCT CASE WHEN u.deactivated_at IS NOT NULL THEN u.id END) AS inactive_members')
            ->selectRaw('COUNT(DISTINCT CASE WHEN '.$ready.' AND '.$roleExists(WarehouseMembership::CAPABILITIES['request']['roles']).' THEN u.id END) AS usable_members');
        foreach(WarehouseMembership::CAPABILITIES as $key=>$capability)$aggregate->selectRaw('COUNT(DISTINCT CASE WHEN '.$ready.' AND '.$roleExists($capability['roles']).' THEN u.id END) AS '.$key);
        $aggregates=$aggregate->groupBy('m.warehouse_id')->get()->keyBy('warehouse_id');
        $warehouses=Warehouse::orderBy('warehouse_id')->get(['warehouse_id','warehouse_name']);$items=[];
        foreach($warehouses as $warehouse){
            $row=$aggregates->get($warehouse->getKey());$item=['id'=>$warehouse->getKey(),'name'=>$warehouse->warehouse_name];
            foreach(['active_members','inactive_members','usable_members',...array_keys(WarehouseMembership::CAPABILITIES)] as $key)$item[$key]=(int)($row?->$key??0);
            $item['status']=$item['active_members']===0?'no_active':($item['usable_members']===0?'no_usable':($item['supervise']===0?'no_supervisor':'covered'));
            $items[]=$item;
        }
        $users=User::query();$total=(clone $users)->count();$active=(clone $users)->whereNull('deactivated_at')->count();
        $activeStaff=(clone $users)->whereNull('deactivated_at')->whereIn('role',['worker','manager']);
        $assigned=self::hasStoredMembership(clone $activeStaff)->count();
        $usable=self::hasUsableMembership(clone $activeStaff)->count();
        $summary=['total'=>$total,'active'=>$active,'inactive'=>$total-$active,'active_admins'=>UserAccess::activeAdmins()->count(),'usable_admins'=>UserAccess::usableAdmins()->count(),
            'assigned_staff'=>$assigned,'unassigned_staff'=>(clone $activeStaff)->doesntHave('warehouseMemberships')->count(),
            'unusable_staff'=>$assigned-$usable,
            'retained_accounts'=>(clone $users)->whereNotNull('deactivated_at')->has('warehouseMemberships')->count()];
        $chartUsers=(clone $users)->when($accounts==='active',fn($q)=>$q->whereNull('deactivated_at'))->when($accounts==='inactive',fn($q)=>$q->whereNotNull('deactivated_at'));
        $roles=(clone $chartUsers)->select('role')->selectRaw('COUNT(*) AS total')->groupBy('role')->pluck('total','role')->all();
        $roles=array_replace(array_fill_keys(array_keys(User::ROLES),0),array_map('intval',$roles));
        $distribution=DB::query()->fromSub((clone $chartUsers)->whereIn('role',['worker','manager'])->select('id')->withCount('warehouseMemberships'),'staff')
            ->selectRaw('SUM(CASE WHEN warehouse_memberships_count = 0 THEN 1 ELSE 0 END) AS none_count, SUM(CASE WHEN warehouse_memberships_count = 1 THEN 1 ELSE 0 END) AS one_count, SUM(CASE WHEN warehouse_memberships_count > 1 THEN 1 ELSE 0 END) AS many_count')->first();
        $membershipDistribution=['Tagság nélkül'=>(int)$distribution->none_count,'Egy raktárhoz rendelt'=>(int)$distribution->one_count,'Több raktárhoz rendelt'=>(int)$distribution->many_count];
        $warnings=['no_active'=>count(array_filter($items,fn($i)=>$i['active_members']===0)),'no_usable'=>count(array_filter($items,fn($i)=>$i['active_members']>0 && $i['usable_members']===0)),
            'no_supervisor'=>count(array_filter($items,fn($i)=>$i['supervise']===0))];
        $warehouseSummary=['total'=>count($items),'with_active'=>count(array_filter($items,fn($i)=>$i['active_members']>0)),
            'without_active'=>$warnings['no_active']];
        return compact('items','summary','roles','membershipDistribution','warnings','warehouseSummary');
    }
}
