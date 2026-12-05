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

    /*
    |--------------------------------------------------------------------------
    | Second factor
    |--------------------------------------------------------------------------
    |
    | After the password, Checkin asks for the authenticator app (TOTP), a
    | passkey or security key, or a code by email: whichever the person set
    | up. "require_second_factor" makes one mandatory: "none", "admins" or
    | "everyone". Until they set one up, people only reach Settings.
    |
    */

    'security' => [
        'require_second_factor' => env('CHECKIN_REQUIRE_SECOND_FACTOR', 'admins'),

        /*
        | Brute force: an account is locked after `account_failures` failed
        | sign-ins (from anywhere) within `window_minutes`; an address is
        | blocked after `address_failures` (whatever the accounts tried).
        | Every new lock lasts twice the previous one, from `lock_minutes`
        | up to `max_lock_minutes`.
        */
        'window_minutes' => (int) env('CHECKIN_LOCK_WINDOW_MINUTES', 15),
        'account_failures' => (int) env('CHECKIN_LOCK_ACCOUNT_FAILURES', 8),
        'address_failures' => (int) env('CHECKIN_LOCK_ADDRESS_FAILURES', 25),
        'lock_minutes' => (int) env('CHECKIN_LOCK_MINUTES', 5),
        'max_lock_minutes' => (int) env('CHECKIN_LOCK_MAX_MINUTES', 1440),

        /*
        | Emails: a sign-in from a new device, a locked account (to the person,
        | with a "this was not me" link), and alerts to the administrators.
        */
        'notify_new_device' => (bool) env('CHECKIN_NOTIFY_NEW_DEVICE', true),
        'notify_locked_account' => (bool) env('CHECKIN_NOTIFY_LOCKED_ACCOUNT', true),
        'alert_administrators' => (bool) env('CHECKIN_ALERT_ADMINISTRATORS', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit log (GDPR)
    |--------------------------------------------------------------------------
    |
    | Entries are deleted after `retention_days` (every night, model:prune).
    | With `mask_ip`, addresses are kept shortened (IPv4 /24, IPv6 /48). A
    | deleted account leaves a pseudonym behind.
    |
    */

    'audit' => [
        'retention_days' => (int) env('CHECKIN_AUDIT_RETENTION_DAYS', 365),
        'mask_ip' => (bool) env('CHECKIN_AUDIT_MASK_IP', false),
        'store_user_agent' => (bool) env('CHECKIN_AUDIT_STORE_USER_AGENT', true),
    ],

];
