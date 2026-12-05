<?php

use App\Http\Controllers\Auth\EmailCodeController;
use App\Http\Controllers\Auth\PasskeyChallengeController;
use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SecurityReportController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

// Sign-in with Google, GitHub and Microsoft (docs/social-login.md).
Route::middleware('throttle:social')->group(function (): void {
    Route::get('auth/{provider}/redirect', [SocialLoginController::class, 'redirect'])->middleware('guest')->name('social.redirect');
    Route::get('auth/{provider}/link', [SocialLoginController::class, 'link'])->middleware(['auth', 'password.confirm'])->name('social.link');
    Route::get('auth/{provider}/callback', [SocialLoginController::class, 'callback'])->name('social.callback');
});

Route::middleware('guest')->group(function (): void {
    // The second step with a code by email.
    Route::middleware('throttle:20,1')->group(function (): void {
        Route::get('email-code', [EmailCodeController::class, 'show'])->name('email-code.show');
        Route::post('email-code', [EmailCodeController::class, 'store'])->name('email-code.store');
        Route::post('email-code/resend', [EmailCodeController::class, 'resend'])->name('email-code.resend');
    });

    // The second step with a passkey or a security key of the same account.
    Route::middleware('throttle:two-factor')->group(function (): void {
        Route::get('two-factor-challenge/passkey/options', [PasskeyChallengeController::class, 'options'])->name('two-factor.passkey.options');
        Route::post('two-factor-challenge/passkey', [PasskeyChallengeController::class, 'store'])->name('two-factor.passkey');
    });
});

// "This was not me": the signed link of the emails about a new sign-in or a locked account.
Route::middleware(['signed', 'throttle:10,1'])->group(function (): void {
    Route::get('security/report/{log}', [SecurityReportController::class, 'show'])->name('security.report');
    Route::post('security/report/{log}', [SecurityReportController::class, 'store'])->name('security.report.store');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
