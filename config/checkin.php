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

        /*
        | Sessions. "Remember me" lasts `remember_days`; a session ends after
        | `session_max_hours` however busy it was (0: only the idle time of
        | SESSION_LIFETIME applies). The administration asks for the password
        | (or a passkey) again when it was last confirmed more than
        | `admin_confirm_minutes` ago (0: never).
        */
        'remember_days' => (int) env('CHECKIN_REMEMBER_DAYS', 30),
        'session_max_hours' => (int) env('CHECKIN_SESSION_MAX_HOURS', 12),
        'admin_confirm_minutes' => (int) env('CHECKIN_ADMIN_CONFIRM_MINUTES', 30),

        /*
        | The network. Checkin answers only at the host of APP_URL, at the
        | domain chosen in Administration → Branding and at `trusted_hosts`
        | (comma separated; a name the load balancer or a monitor asks for).
        | Behind a reverse proxy or a load balancer, `trusted_proxies` lists
        | its addresses (comma separated, CIDR accepted, "*" for any): without
        | it every visitor has the address of the proxy, and one wrong password
        | too many blocks everybody.
        */
        'trusted_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('CHECKIN_TRUSTED_HOSTS', ''))))),
        'trusted_proxies' => env('CHECKIN_TRUSTED_PROXIES'),

        /*
        | The security headers of every response (App\Http\Middleware\SecurityHeaders):
        | frames refused, a Content-Security-Policy with a nonce, HSTS over HTTPS.
        | Turn them off only when the web server writes them itself.
        */
        'headers' => (bool) env('CHECKIN_SECURITY_HEADERS', true),
        'csp' => (bool) env('CHECKIN_CSP', true),
        'hsts_max_age' => (int) env('CHECKIN_HSTS_MAX_AGE', 31536000),

        /*
        | Whoever found a weakness writes here: published at
        | /.well-known/security.txt (RFC 9116). An address or a URL.
        */
        'contact' => env('CHECKIN_SECURITY_CONTACT'),
    ],

    /*
    |--------------------------------------------------------------------------
    | OAuth 2.0 / OpenID Connect
    |--------------------------------------------------------------------------
    |
    | How long tokens live, and how strict the authorization code flow is.
    | PKCE is always S256 (never "plain") and always required of public
    | clients; `require_pkce` asks it of every application, as OAuth 2.1 does —
    | turn it on once every application sends a code challenge.
    |
    */

    'oauth' => [
        'access_token_minutes' => (int) env('CHECKIN_ACCESS_TOKEN_MINUTES', 60),
        'refresh_token_days' => (int) env('CHECKIN_REFRESH_TOKEN_DAYS', 14),
        'require_pkce' => (bool) env('CHECKIN_REQUIRE_PKCE', false),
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

        /*
        | Every entry is also written, as one line of JSON, to this log channel
        | (config/logging.php): "audit" keeps daily files for `retention_days`;
        | "syslog" or "stderr" hand them to a collector (a SIEM) that Checkin
        | cannot rewrite. Empty: the database only.
        */
        'channel' => env('CHECKIN_AUDIT_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Housekeeping (GDPR: no longer than needed)
    |--------------------------------------------------------------------------
    |
    | Accounts that never confirmed their address are deleted after
    | `unverified_days` (0: kept). Locks and blocks that ended are forgotten
    | after `block_days`.
    |
    */

    'retention' => [
        'unverified_days' => (int) env('CHECKIN_UNVERIFIED_RETENTION_DAYS', 0),
        'block_days' => (int) env('CHECKIN_BLOCK_RETENTION_DAYS', 30),
    ],

];
