<?php

namespace App\Http\Controllers\Auth;

use App\Services\TransferWorkflowOperations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CancelEmailChangeController
{
    public function __invoke(Request $request)
    {
        DB::transaction(function () use ($request) {
            $user = app(TransferWorkflowOperations::class)->currentActor($request->user(), exclusive: true);
            DB::table('account_actions')->where('user_id', $user->id)->where('purpose', 'email_change')
                ->whereNull('consumed_at')->update(['consumed_at' => now()]);
        });
        return redirect()->route('profile.edit')->with('status_type','success')->with('status', 'A függő e-mail-cserét visszavontuk.');
    }
}
