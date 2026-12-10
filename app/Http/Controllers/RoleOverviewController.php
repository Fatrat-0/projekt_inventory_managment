<?php

namespace App\Http\Controllers;

use App\Models\{User,WarehouseMembership};
use App\Services\UserAccess;
use App\Support\{InventoryReadSnapshot, ListingReturnContext, RoleReference};
use Illuminate\Http\Request;

final class RoleOverviewController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless($request->user()?->isUsableAdministrator(),403,'A szerepkörök áttekintéséhez használható adminisztrátori fiók szükséges.');
        return InventoryReadSnapshot::run(function () use ($request) {
            abort_unless(UserAccess::usableAdmins()->whereKey($request->user()->id)
                ->where('access_version',(int)$request->user()->access_version)->exists(),403,'Az adminisztrátori hozzáférés időközben megváltozott.');
            $data=$request->validate(['context'=>'nullable|string|max:4096','scope'=>'nullable|in:global,local','selected'=>'nullable|string','compare'=>'nullable|in:1'],['context.*'=>'Érvénytelen listakontextus.','scope.*'=>'Válassz globális vagy helyi szerepkört.','selected.*'=>'Válassz létező szerepkört.','compare.*'=>'Érvénytelen összehasonlítási állapot.']);
            $scope=$data['scope']??'global';$choices=$scope==='global'?User::ROLES:WarehouseMembership::ROLES;
            $selected=$data['selected']??($scope==='global'?'admin':'requester');
            abort_unless(array_key_exists($selected,$choices),422,'Válassz a nézethez tartozó szerepkört.');
            $catalog=['scope'=>$scope,'selected'=>$selected,'compare'=>isset($data['compare'])];
            $context=ListingReturnContext::token($request->query('context'));
            $counts=User::select('role')->selectRaw('COUNT(*) AS total')
                ->selectRaw('SUM(CASE WHEN deactivated_at IS NULL THEN 1 ELSE 0 END) AS active')
                ->selectRaw('SUM(CASE WHEN deactivated_at IS NOT NULL THEN 1 ELSE 0 END) AS inactive')
                ->selectRaw('SUM(CASE WHEN deactivated_at IS NULL AND password_change_required = 1 THEN 1 ELSE 0 END) AS pending')
                ->groupBy('role')->get()->keyBy('role');
            $groups=RoleReference::groups();
            return response()->view('users.roles',compact('context','counts','groups','catalog'))->header('Cache-Control','private, no-store');
        });
    }
}
