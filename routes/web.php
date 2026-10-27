<?php

use App\Http\Controllers\Auth\SocialLoginController;
use App\Http\Controllers\DashboardController;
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

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
