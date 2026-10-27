# Security

## Authentication

- Passwords: bcrypt (12 rounds), Laravel's `Password::defaults()` in production (12+ chars, mixed case, numbers, symbols, not in known breaches).
- Passkeys / security keys: WebAuthn via `laravel/passkeys`, bound to `APP_URL`'s host, user handle derived from `PASSKEYS_USER_HANDLE_SECRET`. Registration requires password confirmation.
- TOTP: Fortify, confirmed on enrolment, recovery codes, password confirmation to enable/disable.
- Google / GitHub / Microsoft (optional, Socialite): only identities connected to an existing account sign in (no account creation); `state` checked on every callback; TOTP still required; no provider token stored; e-mail matching off by default and never for Microsoft. See [social-login.md](social-login.md).
- Rate limits: 5 logins/min per e-mail+IP, 5 two-factor attempts/min, 10 passkey ceremonies/min, 20 social sign-in requests/min per IP, 120 token requests/min per IP.
- Session regenerated at login; `AuthenticateSession` on the admin panel; secure/HttpOnly cookies in production.

## Single sign-on

- Authorization Code only (no implicit, no password grant, device code off). PKCE S256 supported for all clients and required for public ones.
- Redirect URIs matched exactly; secrets stored hashed (Passport); client secrets shown once.
- ID tokens RS256 with `nonce`, `at_hash`, `auth_time`; access tokens 1 h; refresh tokens 14 days, revoked on use (Passport default).
- Consent screen for untrusted applications; per-application access control; suspended people refused at `/oauth/authorize` and logged.
- RP-initiated logout accepts redirects only to registered origins; `id_token_hint` is verified with our own key.
- `/oauth/token`, `/oauth/userinfo`, discovery and JWKS run without session or CSRF; `/oauth/logout` is CSRF-exempt by design (cross-origin POST), it only ends a session.

## Administration

- No separate admin login or UI: the same passkey/2FA-protected session; the `admin` middleware (`User::canAdminister()`) enforces the role on every `/admin/*` route.
- Updates: only administrators can ask for one; the updater verifies that a release's `VERSION` matches its tag, never installs an older build, and refuses tracked files changed by hand unless forced.
- Administrators cannot suspend or demote themselves.
- Every security-relevant event is written to `access_logs` with IP and user agent.

## Known limits / to-do candidates

- Suspending a person does not revoke sessions already open in applications (they expire by themselves). Back-channel logout to the applications would close this gap.
- No admin-enforced "second factor required" policy yet: the launcher nudges, the overview counts.
- Access logs grow without bound; prune them on a schedule.
