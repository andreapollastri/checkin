# Deployment

## Checklist

1. **DNS + TLS** — `checkin.example.com` served over HTTPS only. Passkeys are bound to this hostname: changing it later — in `.env` or from [Administration → Branding](branding.md#domain) — means re-enrolling every passkey and updating the issuer in every application.
2. **Environment**
   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://checkin.example.com
   SESSION_DRIVER=database        # or redis; cookies are Secure and sessions encrypted by default
   CACHE_STORE=redis              # or database
   QUEUE_CONNECTION=database      # mails are queued
   MAIL_*                         # invitations, resets, verification
   CHECKIN_REGISTRATION=false
   PASSKEYS_USER_HANDLE_SECRET=   # a long random string, set once, never rotated
   CHECKIN_REQUIRE_SECOND_FACTOR=everyone   # "admins" at least
   CHECKIN_TRUSTED_PROXIES=10.0.0.5         # the reverse proxy or load balancer in front, if any
   CHECKIN_AUDIT_LOG_CHANNEL=audit          # or syslog / stderr: the audit log, for a collector
   CHECKIN_SECURITY_CONTACT=security@example.com
   ```
3. **Keys** — `php artisan passport:keys` once; store `storage/oauth-private.key` and `oauth-public.key` outside the deploy artefact (or pass them with `PASSPORT_PRIVATE_KEY` / `PASSPORT_PUBLIC_KEY`). Back them up. Rotating them invalidates every token and changes the JWKS `kid`; applications refresh keys automatically.
4. **Database** — `php artisan migrate --force`.
5. **First administrator** — `php artisan checkin:admin you@ap.it`, sign in, add a passkey **and** TOTP (recovery codes in a safe place).
6. **Applications** — `php artisan checkin:client …` per app; set their `CHECKIN_*`; mark production redirect URIs only.
7. **Assets** — `npm ci && npm run build` on the build machine; `php artisan optimize` after deploy.
8. **Scheduler & queue** — `php artisan schedule:run` every minute (retention, the sealing and the nightly check of the audit log, `passport:purge` and the self-updater start from it), a queue worker for mail.
10. **Updates** — once the first release is tagged on GitHub (tag = `VERSION`), the Updates page keeps the installation current: check `APP_UPDATES`, `APP_UPDATE_CHANNEL` and that `git`, `composer` and `npm` are on the scheduler user's `PATH`. Install with `git clone` or as a Cipi/Deployer release so the updater recognises the layout.
9. **Network** — Checkin answers only at the host of `APP_URL` (and at the domain of Administration → Branding): list any other name it must answer at — an internal one a monitor asks for — in `CHECKIN_TRUSTED_HOSTS`. Behind a reverse proxy or a load balancer, list its addresses in `CHECKIN_TRUSTED_PROXIES`: without them every visitor has the address of the proxy, and the locks per address lock everybody. The security headers, the Content-Security-Policy and HSTS are written by Checkin; `CHECKIN_SECURITY_HEADERS=false` leaves them to the web server.
11. **Check** — `php artisan checkin:security-check` reads the configuration as an auditor would and exits with 1 on anything critical: make it the last step of the deploy. Administration → Security shows the same list.

## Behind Cipi / Nginx

Standard Laravel vhost (`public/` as root). Nothing special for OAuth: all endpoints are plain HTTPS routes. Allow `POST /oauth/token` and `/oauth/userinfo` from the applications' servers (they call Checkin server-to-server).

## Upgrades

- Through **Administration → Updates** (or `php artisan app:update apply`) once releases are tagged; by hand: `git pull` → `composer install --no-dev` → `php artisan migrate --force` → `npm run build` → `php artisan optimize`.
- Passport major versions: re-read `App\Providers\PassportServiceProvider`, `App\Oidc\AuthCodeGrant` (it copies one method of league's grant: `completeAuthorizationRequest`) and `App\Oidc\Concerns\RetrievesOidcAuthRequest` (mirrors Passport's trait); the test suite catches drift.

## Backups

Database (people, passkeys, clients, settings, logs), the two key files, and `storage/app/private/branding` (the logo, the icon and the picture of the sign-in page). Passkey credentials cannot be re-created by an administrator. Restore one in a test now and then: a backup nobody has restored is a hope.

## Upgrading to the release with branding and the security pass

- **Everyone signs in once more**: the session cookie has a new name (the `__Host-` prefix) and sessions are encrypted.
- **Host names**: a request for a host other than the one of `APP_URL` now gets a 400. If the installation is also reached by another name (`www.`, an internal one), add it to `CHECKIN_TRUSTED_HOSTS`.
- **Unconfirmed addresses**: people whose e-mail is not verified are sent to confirm it before any application signs them in. Tick *E-mail verified* on their page when you vouch for the address.
- **Redirect URIs**: the ones already registered keep working; a new `http://` one is accepted only for `localhost`, `127.0.0.1` and `*.test`.
- **PKCE**: an application that sends `code_challenge_method=plain`, or a challenge with no method, is refused: it must use `S256` (a confidential application may still send none at all). Check each application once before upgrading.
- **The administration** asks for the password again after half an hour (`CHECKIN_ADMIN_CONFIRM_MINUTES=0` turns it off).
- **Livewire** must be 4.4.14 or newer (`composer install` takes care of it): the releases before have a critical advisory.
- **The Content-Security-Policy has no `unsafe-eval` any more.** Checkin's own pages need nothing; if you added templates of your own with Alpine expressions longer than a property, a call or a comparison (an inline `x-data="{ … }"` with methods, an arrow function), move that code to `resources/js/app.js` as the existing components do, or set `CHECKIN_CSP_SAFE=false` to keep the previous policy. Run `npm run build` (the updater does).
- Run `php artisan migrate --force`; the first `checkin:audit seal` (the scheduler runs it) takes the entries already in the audit log as they are.
