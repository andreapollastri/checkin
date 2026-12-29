# Branding

**Administration → Branding** makes the sign-in page yours: the name, your logo and your icon, the colours, the typeface, the picture beside the form and the words over it, the links to your privacy notice and terms — then the domain the whole installation answers at, and the e-mail domains that may have an account. Nothing needs a deploy; with nothing chosen, Checkin looks and answers as it ships.

![The sign-in page of an organisation: its logo, its colours, its picture and its words beside the form](img/shots/login-branded-1080.webp)

Only administrators open the page, after confirming their password or a passkey, and every change is written to the audit log (*Branding changed*, *Domain changed*) with who made it.

![Administration → Branding: the name, the logo for the light and the dark theme, the icon, and the preview](img/shots/admin-branding-1080.webp)

## Name

Shown on every page, in the title of the browser and in the subject and the sender of the emails. Leave it empty for `APP_NAME`. The sign-in page then reads *Your name · Single sign-on by Checkin*.

## Logo and icon

Your logo takes the place of the padlock at the top of every page — the sign-in page, the launcher, the administration — and your icon the place of Checkin's on the browser tab and on a phone's home screen.

- **Logo** — up to 1 MB, at least 32 × 32. A compact one sits in a square, with the name written beside it. One **at least twice as wide as it is tall** is a wordmark: it already says the name, so the name is not written again (a screen reader still hears it).
- **Logo on dark** — optional, for the dark theme: the same mark in light ink. Without it the one logo is shown on both, so choose one that reads on white and on almost black. It is shown only beside a logo, and leaves with it.
- **Icon** — up to 512 KB, at least 48 × 48. A picture that is not square is centred on a transparent square, never stretched. Pages that are not Checkin's own (a JSON answer opened in a tab) still show the padlock.

Each one is a **JPEG, PNG or WebP** by its content, not by its name. **SVG and ICO are refused**: an SVG is a document that can carry scripts, and nothing needs an ICO any more. Like the picture of the sign-in page, a file is never served as it arrived: it is **drawn again** — as a PNG, transparency kept, no larger than 800 × 200 for a logo and 256 × 256 for an icon — so whatever travelled in it stays behind, and it is served by your installation from an address that carries the hash of the file, as a document that may do nothing at all (`Content-Security-Policy: default-src 'none'; sandbox`, `nosniff`). *Remove* brings the padlock back, in your colours.

The emails carry your name, not the logo: a picture in a message is fetched from your server by whoever opens it, and tells you when.

## Colours

One colour is enough.

- **Primary** — buttons, links and the focus ring. Checkin derives the shades of the light and of the dark theme from it and checks each for contrast (WCAG): a brand colour too pale for white text gets dark text, one too dark for the dark theme is lightened there. The padlock takes it too, until a logo replaces it.
- **Second colour** — the glow of the sign-in panel and the second line of the motto. Empty: a lighter tint of the primary.
- **Panel background** — the ground of the sign-in panel. Empty: almost black.

A colour is written `#rrggbb`. What reaches the page is never what was typed, but hex values Checkin computed from it.

## Typeface

Instrument Sans (the default), Inter, Geist, IBM Plex Sans, DM Sans, Manrope, Source Sans 3, Open Sans, Poppins, Montserrat, Lora, or **System** — the typeface of the device, nothing loaded.

Every one is built into the assets and **served by your installation**. A page loads only the one in use, and no visitor is ever sent to a font host: their address goes to nobody (the reason a web font fetched from a third party needs a legal basis under the GDPR).

## Sign-in page

Beside the form, from 1024 pixels of width:

- **Picture** — a JPEG, PNG or WebP of yours, up to 5 MB and at least 600 × 400, instead of the drawing. It is **drawn again** before it is stored: whatever travelled in the file — where a photo was taken, a comment, anything hidden after the pixels — stays behind. SVG is refused: it is a document that can carry scripts, not a picture. *Remove* brings the drawing back, in your colours.
- **Motto** — two lines; the second takes the brand colours. Empty: *One account. Every app.*
- **Words under the motto** — a sentence about what people are signing in to.

## Privacy and terms

Two links, shown under the sign-in form: where people read how their data is used *before* they type anything (GDPR, art. 13), and the terms of use. Only `http(s)` addresses are accepted.

## Domain

The address of the installation is more than a look. It is the one in every link and email, the **issuer** the applications trust, and the name **passkeys** are bound to. It starts as the host of `APP_URL`; an administrator can move it to another domain — `login.example.com` — without touching the server's configuration.

Before anything changes:

1. Point the DNS record of the domain to the server, and have the web server answer for it with a valid certificate.
2. In Administration → Branding, type the domain and choose **Use this domain…**. Checkin lists what will change and asks you to confirm.
3. Checkin then **asks for itself** at `https://<domain>/.well-known/checkin-domain` and compares the answer with a token it has just made. If anything else answers — another server, no certificate, nothing — the domain is refused and nothing changes.

From the moment it answers:

- The **issuer** is `https://<domain>`. Update it in every application (`SSO_OIDC_ISSUER`, `CHECKIN_URL`, or the discovery address); until then some will refuse the sign-in, because the tokens name an issuer they do not expect. The endpoints the applications call (`/oauth/token`, `/oauth/userinfo`, the keys, the discovery document) keep answering at the old address too, so nothing is unreachable in between.
- **Passkeys stop answering**: a passkey belongs to the address it was created at. People sign in with their password and another second factor, find the old passkeys marked *previous address* in Settings → Security, and add them again. Somebody whose only second factor was a passkey needs it reset from their page (*Reset second factors*). For the same reason Checkin refuses the change to an administrator who could not come back: add an authenticator app or codes by email first.
- **Everyone signs in again**, and pages asked at the old address lead to the new one.
- Every administrator receives an email saying the address changed, and who changed it.

**Back to the host of `APP_URL`**: the button beside the field, or from the server —

```bash
php artisan checkin:domain                        # the address in use, and the names it answers at
php artisan checkin:domain login.example.com      # verify, then use
php artisan checkin:domain login.example.com --force   # when the server cannot reach its own public name
php artisan checkin:domain --reset                # back to APP_URL — also the way out if the domain stops answering
```

Checkin answers **only** at the host of `APP_URL`, at the domain chosen here, and at the names listed in `CHECKIN_TRUSTED_HOSTS`. A request for any other host is refused before anything runs: a forged `Host` header never reaches a link in an email.

## Allowed e-mail domains

Who may have an account at all, by the domain of their address: `example.com`, your own. The field is at the bottom of the page, under the domain; empty, every address is welcome.

![The bottom of Administration → Branding: the domain of the installation, and the e-mail domains that may have an account](img/shots/admin-branding-access-1080.webp)

With a list:

- An address outside it **cannot be registered** (where registration is open), **invited** by an administrator, or **chosen** by somebody changing their own.
- An account that already has one **cannot sign in** — not with a password, a passkey, Google, GitHub or Microsoft, nor a code by email —, its open sessions end at their next request, and it gets no token from any application. On *People* it is marked *Outside the allowed domains*. Nothing of it is deleted: it comes back when the list admits it again, or when an administrator gives it an address inside.
- Somebody who knows the password of such an account is told why they cannot come in; to anybody else the answer is the one of an account that does not exist.

An entry is a domain, and no more than that:

| Written | Admits | Does not admit |
| --- | --- | --- |
| `example.com` | `ada@example.com` | `ada@mail.example.com`, `ada@notexample.com` |
| `*.example.com` | `ada@mail.example.com`, `ada@eu.mail.example.com` | `ada@example.com` |

Separate them with commas; write both to admit a domain and what is under it. Names in other alphabets are compared the way the DNS writes them.

Saving a list is checked before it happens:

- **Nobody locks an administrator out** — themselves first. A list that leaves an active administrator outside is refused, with their addresses: add their domain, or change their role.
- **If accounts are left outside, Checkin says how many and which first.** Confirming signs them out everywhere at once — browsers, "remember me", and the tokens of every application.
- The change is written to the audit log with the list before and after, and **the other administrators are told** by email.

From the server — also the way out, should the list ever be wrong:

```bash
php artisan checkin:email-domains                              # the list, and how many accounts are outside it
php artisan checkin:email-domains example.com '*.example.com'  # keep accounts to these
php artisan checkin:email-domains --clear                      # every address again
```

`checkin:admin` refuses to make an administrator of an address outside the list.

**An application can be kept to fewer domains than the installation**: *Allowed e-mail domains* on [its page](administration.md#applications) — only `example.com` in the payroll, while partners at `*.partners.example` use the rest. It comes on top of *Everyone* or *Assigned people only*: an assigned person with an address outside still does not come in.

A domain says where an address is, not whose it is. Checkin hands an address to an application only once its owner has **confirmed it** by the link in an email, and that rule does not change: the list narrows who may come in, it vouches for nobody.
