<?php

/**
 * The installation, step by step, for the terminal player of the home page:
 * what you type and what it prints. Steps: ['c' => command] typed, ['o' => line | [[text, class], …]] printed,
 * ['bar' => label, 'ms' => …] a progress bar, ['wait' => ms].
 */

return [
    [
        'label' => 'Clone',
        'text' => 'Get the code, on a server with PHP 8.6 (8.4 or newer), a database and HTTPS.',
        'title' => 'checkin — clone',
        'script' => [
            ['c' => 'git clone https://github.com/andreapollastri/checkin.git && cd checkin'],
            ['o' => "Cloning into 'checkin'…", 'd' => 300],
            ['o' => [['Receiving objects: 100%', 'dim'], [' done.', 'ok']], 'd' => 500],
        ],
    ],
    [
        'label' => 'Set up',
        'text' => 'Dependencies, the interface, <code>.env</code>, the key and the database, in one command.',
        'title' => 'checkin — set up',
        'script' => [
            ['c' => 'composer run setup'],
            ['bar' => 'Installing dependencies from lock file', 'ms' => 1200],
            ['o' => [['INFO', 'ok'], ' Application key set successfully.'], 'd' => 300],
            ['bar' => 'Running migrations', 'ms' => 900],
            ['o' => [['✓', 'ok'], ' vite build — built in 1.9s'], 'd' => 300],
        ],
    ],
    [
        'label' => 'Keys',
        'text' => 'The RSA pair that signs every ID token. Back it up: it is who Checkin is.',
        'title' => 'checkin — signing keys',
        'script' => [
            ['c' => 'php artisan passport:keys'],
            ['o' => [['INFO', 'ok'], ' Encryption keys generated successfully.'], 'd' => 400],
            ['o' => [['  storage/oauth-private.key · storage/oauth-public.key', 'dim']], 'd' => 200],
        ],
    ],
    [
        'label' => 'Administrator',
        'text' => 'The first administrator. Sign in and add a passkey right away.',
        'title' => 'checkin — first administrator',
        'script' => [
            ['c' => 'php artisan checkin:admin andrea@example.com --name="Andrea Pollastri"'],
            ['o' => [['INFO', 'ok'], ' Administrator Andrea Pollastri <andrea@example.com> created.'], 'd' => 400],
            ['o' => [['  Sign in at ', 'dim'], ['https://checkin.example.com/login', 'key'], [' and add a passkey or 2FA right away.', 'dim']], 'd' => 200],
        ],
    ],
    [
        'label' => 'Connect an app',
        'text' => 'Register an application: a product of the family takes the lines it prints, any other app the package.',
        'title' => 'checkin — register an application',
        'script' => [
            ['c' => 'php artisan checkin:client Boogle --redirect=https://boogle.example.com/auth/sso/checkin/callback'],
            ['o' => [['INFO', 'ok'], ' Application "Boogle" registered.'], 'd' => 400],
            ['o' => [['SSO_OIDC_SLUG=', 'dim'], ['checkin', 'key']], 'd' => 200],
            ['o' => [['SSO_OIDC_ISSUER=', 'dim'], ['https://checkin.example.com', 'key']], 'd' => 200],
            ['o' => [['SSO_OIDC_CLIENT_ID=', 'dim'], ['9f2c4a1e-…', 'key']], 'd' => 120],
            ['o' => [['SSO_OIDC_CLIENT_SECRET=', 'dim'], ['n3W8x…', 'key']], 'd' => 120],
            ['o' => [['SSO_OIDC_ROLE_CLAIM=', 'dim'], ['roles', 'key']], 'd' => 120],
            ['o' => [['WARN', 'warn'], ' The secret is stored hashed and cannot be shown again.'], 'd' => 300],
        ],
    ],
];
