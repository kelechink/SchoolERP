<?php

use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Account\SupportVisitController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');

    // Second step of signing in.
    Route::get('two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:20,1')->name('two-factor.verify');
});

Route::middleware('auth')->group(function () {
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');

    // Account security (school staff and platform staff alike).
    Route::prefix('account/security')->name('security.')->controller(SecurityController::class)->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/two-factor', 'begin')->name('begin');
        Route::post('/two-factor/confirm', 'confirm')->middleware('throttle:10,1')->name('confirm');
        Route::post('/two-factor/recovery-codes', 'recoveryCodes')->name('recovery');
        Route::delete('/two-factor', 'disable')->name('disable');
        Route::post('/sign-out-others', 'signOutOthers')->name('sign-out-others');
        Route::delete('/devices/{device}', 'forgetDevice')->name('devices.forget');
        Route::put('/policy', 'policy')->name('policy');
        Route::put('/support-access', [SupportVisitController::class, 'setting'])->name('support-access');
    });
});
