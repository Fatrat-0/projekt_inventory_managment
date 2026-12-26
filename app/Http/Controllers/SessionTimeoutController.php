<?php

namespace App\Http\Controllers;

use App\Services\SessionRegistry;
use Illuminate\Http\Request;

final class SessionTimeoutController extends Controller
{
    public function status(Request $request, SessionRegistry $sessions)
    {
        return response()->json($sessions->timeoutState($request))->header('Cache-Control','private, no-store');
    }

    public function activity(Request $request, SessionRegistry $sessions)
    {
        $request->validate(['continue'=>['sometimes','boolean']]);
        return response()->json($sessions->timeoutState($request,true,$request->boolean('continue')))->header('Cache-Control','private, no-store');
    }
}
