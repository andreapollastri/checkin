<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Self-registration
    |--------------------------------------------------------------------------
    |
    | Checkin is invite-only by default: administrators add people from the
    | admin panel (or `php artisan checkin:admin`). Set CHECKIN_REGISTRATION
    | to true to let anyone create an account from the login page.
    |
    */

    'registration' => (bool) env('CHECKIN_REGISTRATION', false),

    /*
    |--------------------------------------------------------------------------
    | First administrator
    |--------------------------------------------------------------------------
    |
    | Created by `php artisan db:seed` when no account has this e-mail.
    |
    */

    'admin' => [
        'name' => env('CHECKIN_ADMIN_NAME', 'Administrator'),
        'email' => env('CHECKIN_ADMIN_EMAIL'),
        'password' => env('CHECKIN_ADMIN_PASSWORD'),
    ],

];
