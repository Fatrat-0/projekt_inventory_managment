<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureActiveSession;
use App\Services\{TransferWorkflowOperations, UserAccess};
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Hash};
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    public function setup(Request $request)
    {
        return $request->user()->password_change_required
            ? response()->view('auth.first-password')->header('Cache-Control', 'private, no-store')
            : redirect()->route('dashboard');
    }

    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        try {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => \App\Support\PasswordPolicy::existingRules('current_password:web'),
            'password' => [...\App\Support\PasswordPolicy::rules(), 'different:current_password'],
        ], [
            'current_password.required' => 'Add meg a jelenlegi jelszavadat.',
            'current_password.current_password' => 'A jelenlegi jelszó hibás.',
            'password.required' => 'Adj meg új jelszót.',


            'password.confirmed' => 'A két jelszó nem egyezik.',
            'password.different' => 'Az új jelszó különbözzön a jelenlegitől.',
        ]);

        $first = (bool) $request->user()->password_change_required;
        $user = DB::transaction(function () use ($request, $validated) {
            $current = app(TransferWorkflowOperations::class)->currentActor($request->user(), exclusive: true, accountSetup: true);
            abort_if($current->password_reset_required, 403, 'A jelszócseréhez a fiókbiztonsági hivatkozás szükséges.');
            if (!Hash::check($validated['current_password'], $current->password)) {
                throw ValidationException::withMessages(['current_password' => 'A jelenlegi jelszó hibás.'])->errorBag('updatePassword');
            }
            UserAccess::revoke($current,'password_changed',$request);
            if ($current->password_change_required) $current->lock_version++;
            $current->forceFill(['password' => Hash::make($validated['password']), 'password_change_required' => false])->save();

            $current->accessEvents()->create(['actor_id' => $current->id, 'action' => 'password_changed', 'changes' => ['access_revoked' => true], 'occurred_at' => now()]);
            return $current;
        }, 3);
        } catch (ValidationException $exception) {
            throw $exception->errorBag('updatePassword')->redirectTo(route($request->user()->password_change_required ? 'password.setup' : 'profile.password'));
        }
        Auth::setUser($user);
        $previousId=$request->session()->getId();
        $request->session()->regenerate(true);
        $request->session()->put(EnsureActiveSession::VERSION_KEY, $user->access_version);
        app(\App\Services\SessionRegistry::class)->rotate($request,$user,$previousId);

        return $first ? redirect()->route('dashboard')->with('status_type','success')->with('status', 'A jelszavad sikeresen megváltozott.') : redirect()->route('profile.password')->with('status_type','success')->with('status', 'password-updated');
    }
}
