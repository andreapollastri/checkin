# Branding

**Administration → Branding** makes the sign-in page yours: the name, the colours, the typeface, the picture beside the form and the words over it, the links to your privacy notice and terms — and the domain the whole installation answers at. Nothing needs a deploy; with nothing chosen, Checkin looks and answers as it ships.

Only administrators open the page, after confirming their password or a passkey, and every change is written to the audit log (*Branding changed*, *Domain changed*) with who made it.

## Name

Shown on every page, in the title of the browser and in the subject and the sender of the emails. Leave it empty for `APP_NAME`. The sign-in page then reads *Your name · Single sign-on by Checkin*.

## Colours

One colour is enough.

- **Primary** — buttons, links and the focus ring. Checkin derives the shades of the light and of the dark theme from it and checks each for contrast (WCAG): a brand colour too pale for white text gets dark text, one too dark for the dark theme is lightened there. The padlock of the logo takes it too.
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
