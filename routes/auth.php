<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::controller(\App\Http\Controllers\Auth\MfaController::class)->prefix('mfa')->name('mfa.')->group(function () {
    Route::get('/ellenorzes', 'challenge')->name('challenge');
    Route::post('/ellenorzes', 'verify')->middleware('throttle:mfa-factor')->name('verify');
    Route::get('/beallitas', 'setup')->name('setup');
    Route::post('/beallitas', 'start')->middleware('throttle:mfa-setup')->name('start');
    Route::post('/aktivalas', 'activate')->middleware('throttle:mfa-factor')->name('activate');
    Route::post('/megszakitas', 'cancel')->name('cancel');
    Route::post('/muvelet/{operation}', 'sensitive')->whereIn('operation', ['disable', 'codes'])->middleware(['auth', 'throttle:mfa-sensitive'])->name('sensitive');
    Route::post('/helyreallitas/{user}', 'adminReset')->middleware(['auth', 'role:admin', 'throttle:mfa-admin'])->name('admin-reset');
});

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login-source');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:reset-request')->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->middleware('throttle:reset-redeem')->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:reset-redeem')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::get('verify-email', EmailVerificationPromptController::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:verify-redeem'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:verify-send')
        ->name('verification.send');

    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])->middleware('throttle:confirm-password');

    Route::put('password', [PasswordController::class, 'update'])->middleware('throttle:change-password')->name('password.update');
    Route::get('elso-bejelentkezes', [PasswordController::class, 'setup'])->name('password.setup');

});

// Pending MFA is not an authenticated guard user, but its own session can still be closed.
// The surrounding web middleware retains CSRF protection.
Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

// GET is scanner-safe; only the validated POST consumes the action.
Route::get('fiokmuvelet/{token}', [\App\Http\Controllers\Auth\AccountActionController::class, 'show'])->name('account.action.show');
Route::post('fiokmuvelet/{token}', [\App\Http\Controllers\Auth\AccountActionController::class, 'store'])->middleware('throttle:account-action')->name('account.action.store');

Route::post('profile/pending-email/cancel', \App\Http\Controllers\Auth\CancelEmailChangeController::class)
    ->middleware(['auth', 'verified', 'throttle:profile-change'])->name('profile.email.cancel');
