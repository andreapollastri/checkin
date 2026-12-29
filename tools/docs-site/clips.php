<?php

/**
 * The clips of the site: short scenes played over the real screenshots of docs/img/shots/ (assets/site.js).
 *
 * A shot: img (the screenshot), cam [scale, focus x, focus y] (the camera: 1 shows the whole width, the focus is
 * a fraction of the picture that the stage centres on), cur [x, y] (where the cursor goes, fractions of the
 * picture, or null), click (the cursor clicks), cap (the caption), ms (how long it lasts).
 *
 * When a screenshot is taken again and its layout moves, check the clips that use it.
 */

return [
    'signin' => [
        'title' => 'Sign in, safely',
        'sub' => 'A passkey, a second factor, or Google',
        'shots' => [
            ['img' => 'login', 'cam' => [1, .5, 0], 'cur' => [.244, .54], 'cap' => 'One sign-in page for every application of the organisation.', 'ms' => 2800],
            ['img' => 'login', 'cam' => [1.9, .25, .3], 'cur' => [.244, .317], 'click' => true, 'cap' => 'A passkey — Touch ID, Face ID, a YubiKey — and no password at all.', 'ms' => 3000],
            ['img' => 'login', 'cam' => [1.9, .25, .37], 'cur' => [.153, .37], 'cap' => 'Or Google, GitHub, Microsoft: for accounts that already exist, never to create one.', 'ms' => 3000],
            ['img' => 'two-factor-challenge', 'cam' => [1.8, .25, .45], 'cur' => [.244, .53], 'cap' => 'After a password, the second factor: the authenticator app…', 'ms' => 2800],
            ['img' => 'two-factor-challenge', 'cam' => [1.8, .25, .4], 'cur' => [.244, .275], 'click' => true, 'cap' => '…a passkey or a security key of the same account…', 'ms' => 2600],
            ['img' => 'two-factor-challenge', 'cam' => [1.8, .25, .6], 'cur' => [.244, .707], 'click' => true, 'cap' => '…or a six-digit code by email, when the phone is not at hand.', 'ms' => 2800],
            ['img' => 'security', 'cam' => [1.4, .48, .3], 'cur' => [.429, .296], 'cap' => 'Each person adds their own: passkeys, the app, codes by email.', 'ms' => 3000],
        ],
    ],
    'launch' => [
        'title' => 'Every application',
        'sub' => 'The launcher, the consent, the roles',
        'shots' => [
            ['img' => 'dashboard', 'cam' => [1, .5, 0], 'cur' => [.6, .3], 'cap' => 'The launcher: the applications this person may open, and nothing else.', 'ms' => 2800],
            ['img' => 'dashboard', 'cam' => [1.7, .33, .2], 'cur' => [.325, .25], 'click' => true, 'cap' => 'One click: Studio signs them in — no second password, no second factor again.', 'ms' => 3000],
            ['img' => 'consent', 'cam' => [1.6, .83, .5], 'cur' => [.81, .6], 'cap' => 'A tool someone else runs asks first, once: what it will know about you.', 'ms' => 3000],
            ['img' => 'consent', 'cam' => [1.7, .83, .6], 'cur' => [.833, .691], 'click' => true, 'cap' => 'Your roles in it travel too, in the roles claim.', 'ms' => 2600],
            ['img' => 'admin-application', 'cam' => [1.45, .78, .42], 'cur' => [.855, .58], 'cap' => 'Who may sign in: everyone or the people assigned — and only your e-mail domains, if you say so.', 'ms' => 3200],
            ['img' => 'admin-application', 'cam' => [1.45, .78, .8], 'cur' => [.855, .9], 'cap' => 'Roles per application: a default for everyone, and each person’s own. The application maps them onto its own.', 'ms' => 3200],
        ],
    ],
    'watch' => [
        'title' => 'Was this you?',
        'sub' => 'Emails, locks, “this was not me”',
        'shots' => [
            ['img' => 'email-new-sign-in', 'cam' => [1.5, .5, .35], 'cur' => [.5, .474], 'cap' => 'A sign-in from a browser or a place not seen lately: the person hears of it.', 'ms' => 3200],
            ['img' => 'email-new-sign-in', 'cam' => [1.9, .5, .45], 'cur' => [.5, .474], 'click' => true, 'cap' => 'One click on “This was not me”…', 'ms' => 2200],
            ['img' => 'report', 'cam' => [1.7, .83, .5], 'cur' => [.833, .629], 'click' => true, 'cap' => '…signs the account out everywhere and sends a link for a new password.', 'ms' => 3200],
            ['img' => 'admin-security', 'cam' => [1.3, .55, .42], 'cur' => [.945, .521], 'cap' => 'Wrong passwords lock the account, or the address: twice as long every time.', 'ms' => 3200],
            ['img' => 'admin-security', 'cam' => [1.5, .4, .84], 'cur' => [.39, .816], 'cap' => 'Who is trying, from where, on how many accounts — and what people reported.', 'ms' => 3000],
        ],
    ],
    'admin' => [
        'title' => 'Run it',
        'sub' => 'People, second factors, the audit log',
        'shots' => [
            ['img' => 'admin-overview', 'cam' => [1.2, .55, .15], 'cur' => [.885, .189], 'cap' => 'The overview: people, applications, sign-ins, who has no second factor yet.', 'ms' => 3000],
            ['img' => 'admin-people', 'cam' => [1.35, .45, .35], 'cur' => [.56, .278], 'cap' => 'People: their role, their second factors, the apps they use, a suspension.', 'ms' => 3000],
            ['img' => 'audit', 'cam' => [1.25, .55, .3], 'cur' => [.589, .198], 'click' => true, 'cap' => 'The audit log: every sign-in, failure, lock, token — and what administrators changed.', 'ms' => 3200],
            ['img' => 'audit', 'cam' => [1.8, .2, .12], 'cur' => [.243, .133], 'click' => true, 'cap' => 'Filter it, export it. Kept 365 days; a deleted account leaves only a pseudonym.', 'ms' => 3000],
            ['img' => 'audit-dark', 'cam' => [1, .5, 0], 'cur' => null, 'cap' => 'Light or dark, as the person prefers.', 'ms' => 2400],
        ],
    ],
];
