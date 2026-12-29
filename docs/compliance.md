# Compliance

What Checkin gives an organisation that answers to the **GDPR**, to **NIS2**, or to an auditor for **SOC 2** or **ISO/IEC 27001** — and what it does not.

A certificate or a report is about an organisation: its people, its processes, its suppliers. No software is "ISO 27001 certified" or "GDPR compliant" by itself, and Checkin is not either. What an identity provider can do is carry the technical controls those frameworks ask of access to systems, and keep the evidence that they work. That is what this page lists, control by control, with where to look. [What stays with you](#what-stays-with-you) is at the end, and is not short.

## The controls

| Control | What Checkin does | Where it is |
| :--- | :--- | :--- |
| **One identity per person** | One account for every application; a stable subject (`sub`) per person; no shared accounts needed | [Applications](../README.md#registering-an-application) |
| **Multi-factor authentication** | Passkeys and security keys (WebAuthn), authenticator app, codes by email; required of the administrators or of everyone (`CHECKIN_REQUIRE_SECOND_FACTOR`); the method really used travels to the applications (`amr`, `acr`) so they can demand it | [Security](security.md#authentication) |
| **Password policy** | 12+ characters, mixed, checked against known breaches; bcrypt; never logged, never exported | [Security](security.md#authentication) |
| **Least privilege** | Applications open to everyone or to the people assigned, and kept to your e-mail domains; accounts kept to your e-mail domains; roles per application in the tokens; two roles on Checkin itself | [Roles](../README.md#roles), [e-mail domains](branding.md#allowed-e-mail-domains) |
| **Privileged access** | The administration asks for the password or a passkey again (`CHECKIN_ADMIN_CONFIRM_MINUTES`); a second factor required of administrators by default; a new administrator, a change of domain and every lock are told to the others; nobody removes the last administrator | [Administration](administration.md) |
| **Joiners, movers, leavers** | Invitation by email; a suspension takes effect at once — sessions, "remember me" and the tokens of every application; deleting an account revokes everything it held | [Administration](administration.md#people) |
| **Session management** | Idle and absolute lifetimes, a bounded "remember me", sessions closed when the password changes or the account is signed out everywhere; cookies `Secure`, `HttpOnly`, `SameSite=Lax`, host-only (`__Host-`) | [Security](security.md#sessions) |
| **Brute force and abuse** | Rate limits per minute; locks per account and per address that double; limits on the forms that send email; no difference between an address with an account and one without | [Security](security.md#authentication) |
| **Audit trail** | Every sign-in, failure, lock, token issued, change to an account and every act of an administrator, with who, when, from where | [Administration](administration.md#audit-log) |
| **Integrity of the audit trail** | Each entry carries a keyed digest and is chained to the one before; a nightly check tells the administrators when an entry was changed, added or removed; entries can be forwarded as they are written to a collector outside the server | [Security](security.md#audit-log) |
| **Detection and alerting** | Emails for sign-ins from new devices and for locks, with *This was not me*; alerts to the administrators; a page of locks, failed attempts by address and reported sign-ins | [Administration](administration.md#security) |
| **Encryption in transit** | HTTPS only: HSTS, cookies that never travel in the clear, redirect URIs that must be HTTPS; tokens signed RS256 with a key of 2048 bits or more | [Security](security.md#the-browser) |
| **Encryption at rest** | Passwords hashed (bcrypt); authenticator secrets and recovery codes encrypted; client secrets hashed; sessions encrypted where they are stored; codes by email kept as an HMAC. Encrypting the database files and the disk is the server's | [Deployment](deployment.md) |
| **Secure configuration** | `php artisan checkin:security-check` reads the installation as an auditor would and fails a deploy on anything critical; the same list is on Administration → Security | [Administration](administration.md#security) |
| **Vulnerability management** | Dependencies checked against known advisories at every push (`composer audit`, `npm audit`) and updated by Dependabot; a private channel to report a weakness ([SECURITY.md](https://github.com/andreapollastri/checkin/blob/main/SECURITY.md)); `/.well-known/security.txt` for your own installation | [SECURITY.md](https://github.com/andreapollastri/checkin/blob/main/SECURITY.md) |
| **Change management** | Updates from the release tags, with a database backup and a rollback; every update asked for, and every change of channel, in the audit log; the nightly update can be turned off where each change must be approved first | [Updates](../README.md#updates) |
| **Data minimisation** | What an application learns is what its scopes allow; untrusted applications ask for consent; no provider token is stored for Google, GitHub or Microsoft; addresses in the audit log can be shortened | [OpenID Connect](oidc.md) |
| **Storage limitation** | The audit log is deleted after `CHECKIN_AUDIT_RETENTION_DAYS`; ended locks, expired tokens and password links are purged; accounts that never confirmed their address can be deleted after `CHECKIN_UNVERIFIED_RETENTION_DAYS` | [Configuration](../README.md#configuration) |
| **Rights of the person** | Access and portability: *Download my data* in Settings → Profile. Rectification: the profile. Erasure: *Delete account*, which leaves a pseudonym in the audit log | [Security](security.md#personal-data) |
| **Transparency** | Links to your privacy notice and terms under the sign-in form; a consent screen that says what an application will know | [Branding](branding.md) |
| **No third parties** | Self-hosted; typefaces, logo and pictures served by the installation; no analytics, no trackers, no content loaded from elsewhere (and a Content-Security-Policy that would refuse it) | [Branding](branding.md#typeface) |
| **Hardened pages** | A Content-Security-Policy with a nonce and neither `unsafe-inline` nor `unsafe-eval` for scripts; no framing; uploads drawn again before they are served | [Security](security.md#the-browser) |

## Where each framework asks for it

The references are the ones an auditor will name. They say where a control is *relevant*: whether it is *sufficient* is for the auditor and for your own risk assessment.

### GDPR — Regulation (EU) 2016/679

| Article | What it asks | In Checkin |
| :--- | :--- | :--- |
| 5(1)(c), 25 | Data minimisation; protection by design and by default | Scopes and consent, invite-only by default, no provider tokens, shortened addresses |
| 5(1)(e) | Storage limitation | Retention of the audit log, of locks, of unverified accounts; purged tokens and links |
| 5(1)(f), 32 | Integrity, confidentiality, security of processing | Second factors, encryption, sessions, brute-force protection, the tamper-evident audit log |
| 13 | Information to the person | Privacy notice and terms on the sign-in page; the consent screen |
| 15, 20 | Access, portability | *Download my data* (JSON) |
| 16 | Rectification | Settings → Profile; administrators for the rest |
| 17 | Erasure | *Delete account*; pseudonyms in the audit log; `checkin:prune-accounts` |
| 30 | Records of processing | The audit log is evidence for yours; the record itself is yours to keep |
| 33, 34 | Notification of a breach | Alerts and the audit log tell you *that* and *what*; notifying is yours |

### NIS2 — Directive (EU) 2022/2555, Article 21(2)

| Point | Measure | In Checkin |
| :--- | :--- | :--- |
| (b) | Incident handling | Alerts, *This was not me*, sign-out everywhere, the audit log and its export as evidence |
| (d) | Supply chain security | Open source, self-hosted, dependencies audited at every push; no service of ours in your sign-ins |
| (e) | Security in acquisition, development and maintenance; vulnerability handling and disclosure | [SECURITY.md](https://github.com/andreapollastri/checkin/blob/main/SECURITY.md), `security.txt`, the test suite, static analysis, dependency audits |
| (f) | Assessing the effectiveness of the measures | `checkin:security-check`, `checkin:audit`, the overview of people without a second factor |
| (h) | Cryptography and encryption | RS256 tokens, WebAuthn, bcrypt, encrypted secrets and sessions, HTTPS only |
| (i) | Access control | Who can sign in where, roles, suspension, the administration's own safeguards |
| (j) | Multi-factor authentication | Passkeys, authenticator app, codes by email; required by policy; reported to the applications |

Points (a), (c) and (g) — risk policies, business continuity and backups, training — are organisational: see below.

### SOC 2 — Trust Services Criteria

| Criterion | About | In Checkin |
| :--- | :--- | :--- |
| CC6.1 | Logical access security | Single sign-on, second factors, encrypted secrets, signed tokens |
| CC6.2 | Registering and authorising users; withdrawing credentials | Invitations, verified addresses, suspension and deletion that revoke everything |
| CC6.3 | Access by role, least privilege, changes and removals | Access per application, roles, every change logged with who made it |
| CC6.6 | Threats from outside the boundary | Brute-force protection, rate limits, security headers, host and proxy checks |
| CC6.7 | Transmission of information | HTTPS only, HSTS, exact HTTPS redirect URIs, PKCE (S256) |
| CC7.1 | Configuration changes and new vulnerabilities | `checkin:security-check`, dependency audits in CI, Dependabot |
| CC7.2, CC7.3 | Monitoring for anomalies; evaluating events | The audit log and its nightly integrity check, alerts, Administration → Security, forwarding to a collector |
| CC8.1 | Change management | Releases with backup and rollback, updates and their settings in the audit log |
| C1.2, P4 | Disposal and retention of confidential and personal information | Retention settings, purges, erasure with pseudonyms |
| P5 | Access of the person to their data | *Download my data*, the profile |

### ISO/IEC 27001:2022 — Annex A

| Control | Title | In Checkin |
| :--- | :--- | :--- |
| A.5.15, A.5.18 | Access control; access rights | Who can sign in where, roles, suspension, the overview and the filters to review them |
| A.5.16, A.5.17 | Identity management; authentication information | One account per person; passwords, passkeys and second factors and how they are issued, reset and revoked |
| A.5.28, A.5.33 | Collection of evidence; protection of records | The tamper-evident audit log, its export, forwarding to a collector |
| A.5.34 | Privacy and protection of PII | See GDPR above |
| A.8.2 | Privileged access rights | The administration's confirmation, required second factor, alerts on new administrators |
| A.8.5 | Secure authentication | WebAuthn, TOTP, rate limits and locks, generic errors, session rules |
| A.8.8 | Management of technical vulnerabilities | Dependency audits, Dependabot, SECURITY.md, self-updates |
| A.8.9 | Configuration management | `checkin:security-check`, everything in `.env` and documented |
| A.8.10, A.8.11 | Information deletion; data masking | Retention and purges; shortened addresses and pseudonyms |
| A.8.15, A.8.16 | Logging; monitoring activities | The audit log, its integrity check, the alerts |
| A.8.24 | Use of cryptography | See NIS2 (h) above |
| A.8.25–A.8.29 | Secure development, coding and testing | Static analysis (PHPStan), 260+ tests of the security behaviour, dependency audits and pinned actions in CI |
| A.8.32 | Change management | See SOC 2 CC8.1 above |

## Evidence, on demand

What to hand an auditor, and how to produce it:

![Administration → Security with the notes of the configuration open: what the installation says of itself](img/shots/admin-security-configuration-1080.webp)

| Evidence | How |
| :--- | :--- |
| Who has access to what | Administration → People and Applications (filters by role, status, second factor) |
| Who did what, and when | Administration → Audit log → *Export CSV* (the export is itself logged) |
| That the log was not altered | `php artisan checkin:audit --json` |
| How the installation is configured | `php artisan checkin:security-check --json`; Administration → Security → *Configuration* |
| Who may have an account, and where | Administration → Branding → *Allowed e-mail domains*; `php artisan checkin:email-domains`; each application's own list on its page |
| Who has no second factor | Administration → People → *Second factor: none*; the overview |
| What Checkin holds about a person | Settings → Profile → *Download my data*, by the person |
| Which version runs, and its changes | Administration → Updates; [CHANGELOG.md](https://github.com/andreapollastri/checkin/blob/main/CHANGELOG.md) |

## What stays with you

Checkin cannot do these, and no audit passes without them:

- **Policies and risk assessment** — an information security policy, an access control policy, a risk register, and somebody accountable for them (ISO 27001 clauses 4–10; NIS2 art. 20 and 21(2)(a)).
- **The legal side of personal data** — the lawful basis, the record of processing (art. 30), the privacy notice the links point to, a DPIA where one is due, and agreements with whoever hosts the server or sends the email (art. 28).
- **Access reviews** — Checkin shows who has what; somebody has to look, regularly, and remove what is no longer needed.
- **Incident response** — who is called, who decides, who notifies the authority and the people within the deadlines (GDPR art. 33: 72 hours; NIS2 art. 23: an early warning within 24 hours). Checkin gives the facts.
- **Backups and continuity** — the database and the two signing keys, restored in a test now and then. Checkin backs up before an update, not every night.
- **The server** — the operating system, the firewall, the TLS certificate, disk encryption, who has a shell on it. Whoever reads the application key and the database reads everything.
- **The applications behind** — Checkin signs people in; what each application lets them do, and how long its own sessions last, is the application's.
- **People** — training, onboarding and offboarding procedures, and a second administrator.

## Known limits

Said plainly, so they are in your risk assessment and not a surprise in an audit:

- **Sessions inside the applications** are theirs: a suspension stops new sign-ins and new tokens at once, but an application that keeps its own long session lets the person stay until it ends. Back-channel logout would close this.
- **The audit chain** proves that entries were not changed or removed in the middle. It cannot prove that the newest ones were not cut off, or resist somebody who holds both the database and the application key: forward the entries to a collector (`CHECKIN_AUDIT_LOG_CHANNEL`) for that.
- **The Content-Security-Policy** allows inline *styles* (`style-src 'unsafe-inline'`), which Livewire and Flux need for the `style` attributes they write. Scripts are another matter: they run only from the installation or with the nonce of the response, and the policy has no `unsafe-eval`.
- **Signing keys** are one pair: rotating them signs everybody out of every application at once. There is no overlap of an old and a new key.
- **Updates** come from the GitHub repository over HTTPS and are checked against their tag, not against a cryptographic signature.
- **RP-initiated logout** ends a session on a request from another site, by design of the standard; it can only sign somebody out.
