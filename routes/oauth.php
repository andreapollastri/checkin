<?php

use App\Http\Controllers\Oauth\ApproveAuthorizationController;
use App\Http\Controllers\Oauth\DenyAuthorizationController;
use App\Http\Controllers\Oidc\DiscoveryController;
use App\Http\Controllers\Oidc\EndSessionController;
use App\Http\Controllers\Oidc\JwksController;
use App\Http\Controllers\Oidc\UserInfoController;
use App\Http\Middleware\EnsureUserMayUseClient;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Middleware\CheckToken;

/*
|--------------------------------------------------------------------------
| OAuth 2.0 / OpenID Connect
|--------------------------------------------------------------------------
|
| Passport's own routes are disabled (Passport::ignoreRoutes) and declared
| here instead, so that /oauth/authorize can check that the signed-in
| person is allowed to use the application. The OpenID Connect endpoints
| (discovery, keys, userinfo, logout) sit next to them.
|
| This file is loaded without the "web" group: stateless endpoints stay
| stateless, and the browser-facing ones opt in explicitly.
|
*/

Route::name('passport.')->prefix('oauth')->group(function (): void {
    Route::post('token', [AccessTokenController::class, 'issueToken'])
        ->middleware('throttle:oauth-token')
        ->name('token');

    Route::get('authorize', [AuthorizationController::class, 'authorize'])
        ->middleware(['web', EnsureUserMayUseClient::class])
        ->name('authorizations.authorize');

    Route::middleware(['web', 'auth'])->group(function (): void {
        Route::post('authorize', [ApproveAuthorizationController::class, 'approve'])
            ->name('authorizations.approve');

        Route::delete('authorize', [DenyAuthorizationController::class, 'deny'])
            ->name('authorizations.deny');
    });
});

Route::name('oidc.')->group(function (): void {
    Route::get('.well-known/openid-configuration', DiscoveryController::class)->name('discovery');

    Route::get('oauth/jwks', JwksController::class)->name('jwks');

    Route::match(['get', 'post'], 'oauth/userinfo', UserInfoController::class)
        ->middleware(['auth:api', CheckToken::using('openid')])
        ->name('userinfo');

    Route::match(['get', 'post'], 'oauth/logout', EndSessionController::class)
        ->middleware('web')
        ->name('logout');
});
