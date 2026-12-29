<?php

use App\Http\Controllers\Admin\AccessLogExportController;
use App\Http\Controllers\Admin\UpdateStatusController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Administration
|--------------------------------------------------------------------------
|
| People, applications, branding, the access log and updates. Livewire pages
| in resources/views/pages/admin, for administrators only (see
| App\Http\Middleware\EnsureUserIsAdmin).
|
| Opening them asks for the password — or a passkey — again when it was last
| confirmed more than CHECKIN_ADMIN_CONFIRM_MINUTES ago: a session left open,
| or taken, is not yet the keys of every account.
|
*/

$confirm = ($minutes = (int) config('checkin.security.admin_confirm_minutes', 30)) > 0
    ? [RequirePassword::using('password.confirm', $minutes * 60)]
    : [];

Route::middleware(['auth', 'verified', 'admin', ...$confirm])->prefix('admin')->name('admin.')->group(function (): void {
    Route::livewire('/', 'pages::admin.overview')->name('overview');

    Route::livewire('users', 'pages::admin.users')->name('users.index');
    Route::livewire('users/create', 'pages::admin.user-form')->name('users.create');
    Route::livewire('users/{user}/edit', 'pages::admin.user-form')->name('users.edit');

    Route::livewire('clients', 'pages::admin.clients')->name('clients.index');
    Route::livewire('clients/create', 'pages::admin.client-form')->name('clients.create');
    Route::livewire('clients/{client}/edit', 'pages::admin.client-form')->name('clients.edit');

    Route::livewire('access-logs', 'pages::admin.access-logs')->name('access-logs.index');
    Route::get('access-logs/export', AccessLogExportController::class)->middleware('throttle:12,1')->name('access-logs.export');
    Route::livewire('security', 'pages::admin.security')->name('security');

    Route::livewire('branding', 'pages::admin.branding')->name('branding');

    Route::livewire('updates', 'pages::admin.updates')->name('updates.index');
    Route::get('updates/status', UpdateStatusController::class)->name('updates.status');
});
