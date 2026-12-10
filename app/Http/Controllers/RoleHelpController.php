<?php

namespace App\Http\Controllers;

use App\Models\{User, WarehouseMembership};
use App\Support\{BusinessReadAccess, RoleReference};
use Illuminate\Http\Request;

/** Informational catalog: deliberately does not depend on the administrative user query. */
final class RoleHelpController extends Controller
{
    public function __invoke(Request $request)
    {
        $access = BusinessReadAccess::current();
        $data = $request->validate(['scope'=>'nullable|in:global,local','selected'=>'nullable|string','compare'=>'nullable|in:1'], [
            'scope.*'=>'Válassz globális vagy helyi szerepkört.', 'selected.*'=>'Válassz létező szerepkört.', 'compare.*'=>'Érvénytelen összehasonlítási állapot.',
        ]);
        $scope = $data['scope'] ?? 'global';
        $selected = $data['selected'] ?? ($scope === 'global' ? $access->actor->role : 'requester');
        abort_unless(array_key_exists($selected, $scope === 'global' ? User::ROLES : WarehouseMembership::ROLES), 422, 'Válassz a nézethez tartozó szerepkört.');
        $catalog = ['scope'=>$scope, 'selected'=>$selected, 'compare'=>isset($data['compare'])];
        $groups = RoleReference::publicGroups();
        $own = ['role'=>User::ROLES[$access->actor->role], 'global'=>$access->admin(), 'memberships'=>$access->ownMemberships()];
        if ($request->expectsJson()) return response()->json(compact('catalog','groups','own'));
        return response()->view('users.role-help', compact('catalog','groups','own'));
    }
}
