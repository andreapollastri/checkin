# Administration

Everything happens under **Administration** in the sidebar (`/admin/*`), with the same session and interface as the rest of Checkin. Only people with role **Administrator** see it; the first one comes from `php artisan checkin:admin` or `db:seed`.

## People

- **Add person** — name, e-mail, optional username, role. Leave the password empty to send an **invitation**: the person receives a link to choose their password (Fortify's reset flow). Tick *E-mail verified* when you trust the address, otherwise they must confirm it first.
- **Second factor** — the list shows 2FA (TOTP) and the number of passkeys. Checkin cannot enrol a passkey for someone: ask them to open *Security* after their first sign-in. The overview counts people without any second factor.
- **Suspend** — the person cannot sign in anywhere; their existing sessions last until they expire (Checkin's session lifetime, the apps' sessions). Delete the person to revoke everything at once.
- **Connected accounts** — the Google, GitHub or Microsoft identities the person connected (only when a provider is configured, see [social-login.md](social-login.md)). You can disconnect one (e.g. a stolen Google account); only the person can connect one, from Settings → Security.
- **Assigned applications** — the restricted applications this person may use. Applications open to everyone are not listed here.
- **Send password link** — re-sends the reset e-mail.
- You cannot suspend or demote yourself.

## Applications

- **Register application** — name, description, launch URL, redirect URIs (one per line, exact), trusted, access mode, assigned people. On save you land on the edit page with the **client secret shown once**, together with the three `.env` lines to paste.
- **Regenerate secret** — invalidates the old one immediately; update the application right after.
- **Disabled** — stops every sign-in to that application (`invalid_client`).
- **Trusted** — no consent screen. Keep it on for your own apps; turn it off for tools other people run.
- **Access** — *Everyone* or *Assigned people only*. The launcher shows a person only the applications they may use.

## Access log

| Event | Source |
| :--- | :--- |
| Signed in / Signed out | Laravel auth events (method: password, passkey, google, github or microsoft) |
| Account connected / disconnected | A Google, GitHub or Microsoft identity connected to or removed from a person |
| Failed sign-in / Locked out | wrong credentials / rate limit |
| 2FA enabled / disabled, Passkey added / removed | Fortify and Passkeys events |
| Password reset | Fortify |
| Token issued | Passport (`AccessTokenCreated`): a successful sign-in to an application |
| App access denied | `EnsureUserMayUseClient` |

Filter by event, person or application. Rows are never updated; prune old ones with a scheduled query if the table grows large.

## Updates

**Updates** shows the installed release and the newest one of the channel, with *Check now*, *Update to …* and *Force update*, the channel switch (stable releases or the main branch) and the nightly update toggle. Each update backs up the database and rolls back on failure; the log of the last run is on the page. The scheduler must be running (`* * * * * php artisan schedule:run`). See the README's *Updates* section and `php artisan app:update`.

## Routine

- `passport:purge` and the updater run from the scheduler (`routes/console.php`).
- Watch the overview: failed sign-ins in the last 24 hours, people without a second factor, and the update banner.
