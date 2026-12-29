<?php

use App\Branding\BrandImage;
use App\Http\Controllers\Branding\BrandImageController;
use App\Http\Controllers\Branding\DomainCheckController;
use App\Http\Controllers\SecurityTxtController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public, without a session
|--------------------------------------------------------------------------
|
| Loaded without the "web" group: no cookie is set and nothing is remembered.
|
*/

// The pictures of Administration → Branding: the sign-in page, the logo, the icon of the tab.
Route::get('branding/{kind}/{hash}', BrandImageController::class)
    ->whereIn('kind', BrandImage::kinds())
    ->where('hash', '[a-f0-9]{32}')
    ->middleware('throttle:240,1')
    ->name('branding.image');

// What Checkin asks itself at a domain before using it; answers only while a check runs.
Route::get('.well-known/checkin-domain', DomainCheckController::class)
    ->middleware('throttle:30,1')
    ->name('well-known.domain');

// Where to report a weakness (RFC 9116), when CHECKIN_SECURITY_CONTACT is set.
Route::get('.well-known/security.txt', SecurityTxtController::class)
    ->middleware('throttle:30,1')
    ->name('well-known.security');
