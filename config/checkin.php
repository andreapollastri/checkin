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

    /*
    |--------------------------------------------------------------------------
    | Sign-in with Google, GitHub and Microsoft
    |--------------------------------------------------------------------------
    |
    | Providers are enabled by their credentials in config/services.php. They
    | never create accounts: an external identity signs in only once it is
    | connected to an existing person, from Security settings.
    |
    | With link_by_email, the first sign-in with Google or GitHub also connects
    | the identity to the account with the same e-mail, when the provider has
    | verified that address. Microsoft is never matched by e-mail.
    |
    */

    'social' => [
        'link_by_email' => (bool) env('CHECKIN_SOCIAL_LINK_BY_EMAIL', false),
    ],

];
