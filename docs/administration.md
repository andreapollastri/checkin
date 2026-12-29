# Administration

Everything happens under **Administration** in the sidebar (`/admin/*`), with the same session and interface as the rest of Checkin. Only people with role **Administrator** see it; the first one comes from `php artisan checkin:admin` or `db:seed`.

Opening it asks for your password — or a passkey — again when you last confirmed it more than half an hour ago (`CHECKIN_ADMIN_CONFIRM_MINUTES`): a session left open is not yet the keys of every account. A page already open stops working the moment its administrator is demoted or suspended.

## People

- **Add person** — name, e-mail, optional username, role. Leave the password empty to send an **invitation**: the person receives a link to choose their password (Fortify's reset flow). Tick *E-mail verified* when you trust the address, otherwise they must confirm it first.
- **Second factor** — the list shows the authenticator app (2FA), the number of passkeys and codes by email; the filter finds the people with none. Checkin cannot enrol a passkey for someone: ask them to open *Security* after their first sign-in. With `CHECKIN_REQUIRE_SECOND_FACTOR` (`admins` by default, or `everyone`) they must add one — app, passkey or codes by email — before anything else. The overview and Security count people without any second factor.
- **Suspend** — the person cannot sign in anywhere, **from that moment**: their open sessions end at the next request, "remember me" stops working, and the access and refresh tokens of every application are revoked (*Signed out everywhere* in the audit log). An application that keeps a session of its own lets them stay until it ends.
- **New password** — a password you choose for somebody signs them out everywhere too, and they are told by email.
- **Reset second factors** — for somebody who lost their phone or their key: the authenticator app, the passkeys and the codes by email are removed, the account is signed out everywhere, and the person sets them up again after signing in with the password. They are told by email. Do it only once you know it is really them asking.
- **Role** — making somebody an administrator is told to the other administrators by email.
- **Connected accounts** — the Google, GitHub or Microsoft identities the person connected (only when a provider is configured, see [social-login.md](social-login.md)). You can disconnect one (e.g. a stolen Google account); only the person can connect one, from Settings → Security.
- **Assigned applications** — the restricted applications this person may use. Applications open to everyone are not listed here.
- **Send password link** — re-sends the reset e-mail.
- **Outside the allowed domains** — the status of somebody whose address is not in the [e-mail domains](branding.md#allowed-e-mail-domains) the installation admits: they cannot sign in. You can still rename, suspend or delete them, or give them an address inside; a new address outside the list is refused.
- You cannot suspend or demote yourself, and the last administrator cannot delete their own account.

![People: role, second factors, applications, last sign-in and status of everyone](img/shots/admin-people-1080.webp)

## Applications

- **Register application** — name, description, launch URL, redirect URIs (one per line, exact, HTTPS: `http` only for `localhost`, `127.0.0.1` and `*.test`), trusted, access mode, assigned people. On save you land on the edit page with the **client secret shown once**, together with the `.env` lines to paste, for a product of the family and for the client package.
- **Regenerate secret** — invalidates the old one immediately; update the application right after.
- **Disabled** — stops every sign-in to that application (`invalid_client`).
- **Trusted** — no consent screen. Keep it on for your own apps; turn it off for tools other people run.
- **Access** — *Everyone* or *Assigned people only*. The launcher shows a person only the applications they may use.
- **Allowed e-mail domains** — on top of the access: `example.com`, `*.example.com`. With a list, only people whose address is in one of the domains sign in, even when they are assigned; the page says how many assigned people a list would leave out, and the list of applications shows it beside the access. Empty: any address. The same list for the whole installation is in [Branding](branding.md#allowed-e-mail-domains).
- **Roles** — the *default roles* of the application and the roles of each person there, comma separated. They travel in the `roles` claim (scope `roles`); the application maps them onto its own roles. See [oidc.md](oidc.md#roles).

![An application: client id, discovery URL, launch and redirect addresses, who can sign in, and the roles](img/shots/admin-application-1080.webp)

## Audit log

Everything security-relevant, and every change made by an administrator, with who made it (*By*). Filter by kind (sign-ins and accounts, or administration), event, person or application; **Export CSV** downloads what the filters show (and is logged too). Entries the person reported as *not me* are marked.

| Event | Source |
| :--- | :--- |
| Signed in / Signed out | Laravel auth events (method: password, passkey, google, github or microsoft) |
| Account connected / disconnected | A Google, GitHub or Microsoft identity connected to or removed from a person |
| Failed sign-in / Locked out | wrong credentials / rate limit |
| 2FA enabled / disabled, Passkey added / removed | Fortify and Passkeys events |
| Password reset | Fortify |
| Token issued | Passport (`AccessTokenCreated`): a successful sign-in to an application |
| App access denied | `EnsureUserMayUseClient` |
| Second factor failed, Codes by email on / off | the second step (app, passkey, email) |
| New device | a sign-in from a browser or network not seen in 90 days (the person gets an email) |
| Account locked / Address blocked / Unblocked | brute-force protection, and an administrator lifting a lock |
| Reported as not me | the person used the link of an email, or *Not me* in Settings → Security |
| Person added / changed / suspended / reactivated / deleted | People pages (the changed fields, never the password) |
| Application registered / changed / deleted, Secret regenerated | Applications pages (never the secret) |
| Signed out everywhere, Second factors reset, Password link sent | What an administrator did to a person's access |
| Password changed, E-mail changed, Profile changed | Settings, by the person (the address before, never the password) |
| Own data exported, Account deleted | *Download my data*; an account deleted by its owner or by retention |
| Branding changed, Domain changed | Administration → Branding (what changed; the addresses before and after) |
| Update requested, Update settings changed | Administration → Updates (the channel, the nightly update) |

![The audit log: sign-ins, tokens issued, second factors and changes, with filters and the CSV export](img/shots/audit-1080.webp)

GDPR: entries older than `CHECKIN_AUDIT_RETENTION_DAYS` (365) are deleted every night, `CHECKIN_AUDIT_MASK_IP=true` keeps addresses shortened, and deleting a person replaces their e-mail, address and browser with a pseudonym in every entry about them.

The log is **tamper-evident**: every entry carries a digest and is chained to the one before, and a check every night emails the administrators when one was changed, added or removed. From the server, at any time:

```bash
php artisan checkin:audit            # seals what is pending, checks every entry; exit code 1 when something does not add up
php artisan checkin:audit --json     # the same, for a monitor or an auditor
```

`CHECKIN_AUDIT_LOG_CHANNEL=audit` (or `syslog`, `stderr`) also writes every entry as a line of JSON for a log collector. See [security.md](security.md#audit-log).

## Security

**Configuration** comes first: this installation read as an auditor would — debug mode, HTTPS, cookies, the second-factor policy, administrators without a second factor, the signing key, the mailer, the scheduler — with what to change for each. What has to be fixed is in sight at once; when there are only notes, the card says *nothing to fix* and keeps them behind *Show notes*. The same list from the server, failing a deploy on anything critical:

```bash
php artisan checkin:security-check
```

Then brute-force protection at work: the accounts locked and the addresses blocked right now (with **Unlock**), the failed attempts of the last 24 hours by address, the sign-ins people reported as not theirs, the second-factor policy and the emails sent. Thresholds: `CHECKIN_LOCK_*` in `.env`.

![Administration → Security: locks in force, failed attempts by address, sign-ins reported as not theirs](img/shots/admin-security-1080.webp)

## Branding

The name, your **logo** and the icon of the browser tab, the colours, the typeface, the picture of the sign-in page and its words, the links to your privacy notice and terms; the **domain** the installation answers at — verified before it is used, because it is also the issuer the applications trust and the address passkeys are bound to —; and the **e-mail domains** that may have an account. See [branding.md](branding.md).

![Administration → Branding: the name, the logo for the light and the dark theme, the icon, and the preview](img/shots/admin-branding-1080.webp)

## Updates

**Updates** shows the installed release and the newest one of the channel, with *Check now*, *Update to …* and *Force update*, the channel switch (stable releases or the main branch) and the nightly update toggle. Each update backs up the database and rolls back on failure; the log of the last run is on the page. The scheduler must be running (`* * * * * php artisan schedule:run`). See the README's *Updates* section and `php artisan app:update`.

## Routine

- `passport:purge`, `model:prune` (the audit log) and the updater run from the scheduler (`routes/console.php`).
- Watch the overview: failed sign-ins in the last 24 hours, people without a second factor, and the update banner.

![The overview: people, applications, sign-ins of the week, people without a second factor, the latest activity](img/shots/admin-overview-1080.webp)
