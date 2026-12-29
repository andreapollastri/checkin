# Security

## Authentication

- Passwords: bcrypt (12 rounds), Laravel's `Password::defaults()` in production (12+ chars, mixed case, numbers, symbols, not in known breaches).
- Passkeys / security keys: WebAuthn via `laravel/passkeys`, bound to `APP_URL`'s host, user handle derived from `PASSKEYS_USER_HANDLE_SECRET`. Registration requires password confirmation.
- Second factor after the password, whichever the person set up: the **authenticator app** (TOTP, Fortify, confirmed on enrolment, recovery codes), a **passkey or security key** of the same account (only its own credentials are offered), or a **code by email** (6 digits, 10 minutes, this browser only, 5 attempts, stored as an HMAC). A passkey used without a password, with user verification, counts as both factors.
- `CHECKIN_REQUIRE_SECOND_FACTOR` (`none`, `admins` — the default —, `everyone`): until a second factor is set up, the person reaches only Settings → Security; applications and `/oauth/authorize` wait. The last second factor cannot be removed while one is required.
- Google / GitHub / Microsoft (optional, Socialite): only identities connected to an existing account sign in (no account creation); `state` checked on every callback; the second factor still applies; no provider token stored; e-mail matching off by default and never for Microsoft. See [social-login.md](social-login.md).
- Rate limits (per minute): 5 logins per e-mail+IP and 20 per IP, 5 second-factor attempts per account and 20 per IP, 10 passkey ceremonies, 20 code-by-email requests, 20 social sign-in requests per IP, 120 token requests per IP.
- **Brute force** (`App\Security\BruteForce`), on a longer window: wrong passwords, codes and passkeys are counted per account (from anywhere) and per address (whatever the account). Past `CHECKIN_LOCK_ACCOUNT_FAILURES` (8) in `CHECKIN_LOCK_WINDOW_MINUTES` (15) the account is locked — even against the right password —, past `CHECKIN_LOCK_ADDRESS_FAILURES` (25) the address is blocked. Every new lock within a day lasts twice as long (5, 10, 20… minutes up to a day). Resetting the password stays open. Administration → Security lists the locks and lifts them.
- **Emails**: a sign-in from a browser or network not seen in 90 days, and a locked account, are sent to the person with a **"This was not me"** link (signed, 7 days). Reporting signs the account out everywhere (sessions, "remember me", access and refresh tokens of every application), sends a link to choose a new password and alerts the administrators, who also hear of every lock (once an hour per account or address). Settings → Security shows the recent activity with *Not me* on each line.
- **Suspended accounts** are refused at every door — password, passkey, Google, GitHub or Microsoft, the second step — and told so only when the password is right. To anybody else the answer is the same as for an account that does not exist.
- **"Forgot your password?"** answers the same for an address with an account and one without, and the forms that send email (password link, registration, verification) accept a few requests a minute per address.
- The **code by email** is in the body of the message, never in its subject: a subject is what a lock screen and a mail log show.

![The second step of a sign-in: a passkey or a security key, the authenticator app, or a code by email](img/shots/two-factor-challenge-1080.webp)

![Settings → Security: the passkeys of the account, codes by email, and the recent activity](img/shots/security-1080.webp)

![The email of a sign-in from a new browser, with its “This was not me” button](img/shots/email-new-sign-in-1080.webp)

![“Was this you?”: one click signs the account out everywhere and sends a link for a new password](img/shots/report-1080.webp)

## Sessions

- A session is **regenerated** at sign-in and lasts `SESSION_LIFETIME` minutes idle (120) and `CHECKIN_SESSION_MAX_HOURS` hours in all (12), however busy. "Remember me" lasts `CHECKIN_REMEMBER_DAYS` (30), not Laravel's four hundred.
- The cookie is `Secure`, `HttpOnly`, `SameSite=Lax` and, over HTTPS, carries the `__Host-` prefix: the browser accepts it only from this exact host, so a sibling subdomain cannot plant one. Sessions are encrypted where they are stored.
- **A changed password closes every other session**, wherever it is open (`AuthenticateSession` on every page). A password chosen by an administrator, or from the link of *Forgot your password?*, also revokes the tokens of every application; the person is told by email.
- **Signing out everywhere** (`App\Security\AccountSessions`) — after a suspension, a sign-in reported as *not me*, a reset of the second factors, a deleted account — deletes the sessions kept in the database and, with any other driver, closes each one at its next request.
- A **suspension takes effect at once**: the open sessions end at their next request, "remember me" stops working, and access and refresh tokens are revoked.
- The **administration** asks for the password — or a passkey — again when it was last confirmed more than `CHECKIN_ADMIN_CONFIRM_MINUTES` ago (30). A sign-in made at the keyboard counts; a session brought back by "remember me" does not.
- Changing the **e-mail address** takes the password: the address is where the password links go. The old address is told, the new one must be confirmed, and until then no application is given it (see below).

## The browser

Every response carries the headers that tell the browser what a page may do (`App\Http\Middleware\SecurityHeaders`):

- `X-Frame-Options: DENY` and `frame-ancestors 'none'`: the sign-in form and the consent screen cannot be laid under another site's buttons.
- A **Content-Security-Policy**: scripts only from this installation, inline ones only with the nonce of the response; no plugins, no frames, no foreign origin for styles, pictures, fonts or connections. Markup that slipped into a page does not become code: the policy has **neither `'unsafe-inline'` nor `'unsafe-eval'`** for scripts. Livewire runs the build of Alpine that reads the expressions of the templates with a parser of its own instead of turning them into functions (`config/livewire.php`, `csp_safe`), and what the pages do in the browser — passkeys, the second step, copying a setup key — lives in one file of this installation, `resources/js/app.js`. A test reads every template and fails on anything the strict policy would refuse. `CHECKIN_CSP_SAFE=false` brings `'unsafe-eval'` back, and nothing else, should a template of your own need the other build. The policy has no `form-action`: after a sign-in the browser is redirected to the application, and browsers apply that directive to the whole chain. Styles still allow `'unsafe-inline'`: the frameworks write `style` attributes.
- `Strict-Transport-Security` (a year, with subdomains) over HTTPS, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`, a `Permissions-Policy` that leaves only WebAuthn on, and `Cache-Control: no-store` on pages — a recovery code or a client secret is not kept by the browser.
- Checkin answers **only at its own names**: the host of `APP_URL`, the domain of [Branding](branding.md#domain) and `CHECKIN_TRUSTED_HOSTS`. Any other `Host` is refused with a 400 before anything runs — a forged one would otherwise end up in the link of a password email. `/up` answers anywhere, for the load balancer.
- Behind a reverse proxy, `CHECKIN_TRUSTED_PROXIES` lists its addresses: only then are the forwarded address and scheme believed. Without it every visitor has the address of the proxy, and the locks per address lock everybody.

`CHECKIN_SECURITY_HEADERS=false` (or `CHECKIN_CSP=false`) leaves them to the web server.

## Single sign-on

- Authorization Code only (no implicit, no password grant, device code off). PKCE is **S256 or nothing** — `plain` is refused, said or implied —, required of public clients and, with `CHECKIN_REQUIRE_PKCE=true`, of every application (OAuth 2.1).
- Redirect URIs matched exactly, and registered only when they are one HTTPS address: no wildcard, no fragment, no credentials, `http` for the machine itself alone (`localhost`, `127.0.0.1`, `*.test`). Secrets stored hashed (Passport); client secrets shown once.
- **An address nobody confirmed is never handed to an application.** Somebody who registers with, or changes their address to, one that is not theirs gets no authorization code, no refreshed token and no answer from UserInfo until they confirm it: an application that recognises people by their e-mail cannot be made to take one person for another.
- UserInfo asks again what the token was issued for: a person suspended, taken off the application or with an unconfirmed address is refused, even with a token that has not expired.
- The answer to the application names the issuer (`iss`, RFC 9207): an application that signs in with several providers can tell an answer of Checkin from one planted by another.
- ID tokens RS256 with `nonce`, `at_hash`, `auth_time`, and the `amr`/`acr` of the sign-in really made (password, one-time code, passkey, federated; `mfa` when two factors were used): applications can require a second factor. Access tokens 1 h (`CHECKIN_ACCESS_TOKEN_MINUTES`); refresh tokens 14 days (`CHECKIN_REFRESH_TOKEN_DAYS`), revoked on use (Passport default).
- `roles` scope: the roles of the person in that application (Administration → Applications → Roles), for the products of the family and any client that maps groups to roles.
- Consent screen for untrusted applications; per-application access control; suspended people refused at `/oauth/authorize` and logged.
- RP-initiated logout accepts redirects only to registered origins; `id_token_hint` is verified with our own key.
- `/oauth/token`, `/oauth/userinfo`, discovery and JWKS run without session or CSRF; `/oauth/logout` is CSRF-exempt by design (cross-origin POST), it only ends a session.

## Administration

- No separate admin login or UI: the same passkey/2FA-protected session; the `admin` middleware (`User::canAdminister()`) enforces the role on every `/admin/*` route **and on every action of a page already open**: somebody demoted or suspended cannot go on from a page they had loaded.
- Opening the administration asks for the password or a passkey again (`CHECKIN_ADMIN_CONFIRM_MINUTES`).
- The role is never taken from a form: it is given by an administrator, or by `checkin:admin`.
- The other administrators are told by email of a **new administrator** and of a **change of domain**; nobody deletes the last administrator, their own account included.
- **Reset second factors** (a person's page), for somebody who lost their phone or their key: logged, signed out everywhere, and told to the person.
- `php artisan checkin:security-check` — and Administration → Security — reads the configuration as an auditor would: debug mode, HTTPS, cookies, the second-factor policy, administrators without one, the signing key and its permissions, the mailer, the scheduler. It fails (exit code 1) on anything critical: put it in the deploy.
- Updates: only administrators can ask for one; the updater verifies that a release's `VERSION` matches its tag, never installs an older build, and refuses tracked files changed by hand unless forced.
- Administrators cannot suspend or demote themselves.

## Audit log

- Every security-relevant event — and every change an administrator makes to people, applications, branding and updates, with who made it — is written to the audit log (`access_logs`) with IP and user agent. Secrets never reach it. The export to CSV writes as text any cell a spreadsheet would run as a formula: a browser's name and a typed address are chosen by whoever tried to sign in.
- **Tamper-evident** (`App\Audit\AuditChain`). Each entry is written with a **digest**: an HMAC of its content with a key derived from the application key. Somebody who can write to the database, and nothing else, cannot change an entry or add one without it showing. Entries are then **sealed** in order, every minute: each receives the HMAC of the seal before it, its id and its digest, so one that disappears breaks the chain at the next.
- `php artisan checkin:audit` seals what is pending and checks everything; it runs every night and **emails the administrators** when an entry was changed, removed or written by something else. Retention keeps the chain whole: the seal of the last entry deleted stays as the anchor of the ones that remain. An erased account (below) is *redacted*: marked, counted, and the chain around it still holds.
- `CHECKIN_AUDIT_LOG_CHANNEL` hands every entry, as one line of JSON, to a log channel as it is written: `audit` (daily files in `storage/logs`, kept as long as the entries), `syslog`, `stderr` — whatever takes it to a collector **this server cannot rewrite**. That is what proves the newest entries were not cut off, which no chain kept in the same database can.

## Personal data

- **Kept for less time**: the audit log for `CHECKIN_AUDIT_RETENTION_DAYS` (365), locks and blocks that ended for `CHECKIN_BLOCK_RETENTION_DAYS` (30), expired tokens and password links purged every night, accounts that never confirmed their address deleted after `CHECKIN_UNVERIFIED_RETENTION_DAYS` when set.
- **Less of it**: addresses can be shortened in the audit log (`CHECKIN_AUDIT_MASK_IP`: IPv4 /24, IPv6 /48) and the browser left out (`CHECKIN_AUDIT_STORE_USER_AGENT=false`); an application learns what its scopes allow, and untrusted ones ask first.
- **Access and portability** (GDPR art. 15, 20): Settings → Profile → *Download my data* — the account, the second factors that exist, connected accounts, applications and roles, and what the audit log says. No secret is in it: no password hash, no authenticator secret, no key material.
- **Erasure** (art. 17): deleting an account removes its passkeys, connected accounts and assignments, revokes its tokens, and leaves a pseudonym (`Deleted account #…`) in its entries of the audit log and in the failed attempts typed with its address.
- **Nobody else**: self-hosted, typefaces served by the installation, no analytics, nothing loaded from another origin.

![Settings → Profile: the name and the address, Download my data, Delete account](img/shots/profile-1080.webp)

The frameworks these answer to, article by article and control by control: [compliance.md](compliance.md).

## Known limits

- A suspension revokes the tokens of every application at once, but an application that keeps a long session of its own lets the person stay until it ends. Back-channel logout to the applications would close this gap.
- The audit chain cannot prove that the newest entries were not cut off, nor resist somebody who holds both the database and the application key: forward the entries to a collector for that.
- The Content-Security-Policy still allows inline **styles** (`style-src 'unsafe-inline'`): Livewire and Flux write `style` attributes. Scripts need the nonce of the response, and nothing is evaluated from text.
- One signing key pair: rotating it signs everybody out of every application at once.
- Updates are checked against their release tag, not against a cryptographic signature.
