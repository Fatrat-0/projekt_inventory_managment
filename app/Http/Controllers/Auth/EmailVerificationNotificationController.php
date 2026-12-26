<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\UserAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new email verification notification.
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return \App\Support\AuthRedirect::intended($request);
        }
        $returnRoute = \App\Support\AccountState::emailAllowed($request->user()) ? 'profile.edit' : 'verification.notice';

        if (!UserAccess::mailAvailable()) {
            return redirect()->route($returnRoute)->withErrors(['email' => 'A megerősítő linkhez kézbesítő levelező szükséges.']);
        }
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
                $user = app(\App\Services\TransferWorkflowOperations::class)->currentActor($request->user(), exclusive: true, accountSetup: true);
                app(\App\Services\AccountActions::class)->issue($user, 'verify');
            });
        } catch (TransportExceptionInterface) {
            return redirect()->route($returnRoute)->withErrors(['email' => 'A levelező nem tudta elküldeni a megerősítő linket.']);
        }

        return redirect()->route($returnRoute)->with('status_type','info')->with('status', 'verification-link-sent');
    }
}
