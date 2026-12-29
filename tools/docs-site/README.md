# checkin.web.ap.it — the docs site

The site Netlify publishes from `docs/` is **built**, not written by hand: change the sources here, run the build,
and commit both. It shares the look and the machinery of [larapilot.web.ap.it](https://larapilot.web.ap.it/),
[studio.web.ap.it](https://studio.web.ap.it/), [hackly.web.ap.it](https://hackly.web.ap.it/),
[boogle.web.ap.it](https://boogle.web.ap.it/), [indiestats.web.ap.it](https://indiestats.web.ap.it/) and
[newsletter.web.ap.it](https://newsletter.web.ap.it/), in Checkin's pink.

| Source | What it is |
| --- | --- |
| `pages/home.php`, `pages/404.php` | The home page and the page for an address that is not there |
| `readme-pages.php` | **The docs.** The `## ` sections of `README.md` are pages, and so are the files of `docs/` (`security.md`, `oidc.md`…): one text to keep right. The map at the top says which section or file goes to which address |
| `partials/layout.php` | The shell of every page: head and SEO, header, docs sidebar and table of contents, footer with the family, search |
| `helpers.php` | `shot()`, `clips()`, `term()`, `install_player()`, `code()`, `callout()`, `table()`, `cards()`, `icon()`, `logo()`, the addresses of the screenshots (`shot_url()`) and the order of the docs (`nav_sections()`) |
| `family.php` | The products of the family, scrolling in the footer — the same band on every site of the family |
| `clips.php` | The clips: short scenes over the real screenshots — a camera that pans and zooms, a cursor that clicks, a caption |
| `install-steps.php` | The installation step by step, for the terminal of the home page |
| `legacy.json` | Old anchors of the home page and the page each one lives on now (none yet) |
| `assets/` | `site.css`, `site.js` (search, theme, clips, terminal), and the fonts — Geist, Geist Mono, Caveat (OFL) |
| `media.mjs` | The PNGs of `.shots/` as WebP in `docs/img/shots/` (full size and 1080 wide), and the icons from `docs/favicon.svg` |
| `og.mjs` | One 1200×630 social card per page in `docs/og/` |

## Build

```bash
php tools/docs-site/build.php      # always: pages, search.json, sitemap.xml, robots.txt, llms.txt, llms-full.txt, manifest
cd tools/docs-site && npm install  # sharp, playwright-core — only for the Node steps
node media.mjs                     # when a screenshot changed
node og.mjs --chrome=/path/to/chrome   # when a title changed
```

`build.php` needs only PHP 8.1. It writes every page to `docs/<path>/index.html` and the search index the ⌘K dialog
reads, checks every link between the pages, and reports each one that leads nowhere. Preview with
`php -S 127.0.0.1:8090 -t docs`, then open what you changed in light and dark, on a laptop and on a phone.

**Changing the docs means changing `README.md` or a file of `docs/`** and building again. A picture is written
`![what it shows](docs/img/shots/<name>-1080.webp)` in the README, `![what it shows](img/shots/<name>-1080.webp)` in
`docs/`, on a line of its own: GitHub shows it, and the site frames it. Keep the sections that become pages free of
raw HTML blocks (`<details>`, `<table>`): the site does not draw them.

## Screenshots

The pictures are Checkin's real screens, 1440×900 at 2×, as PNGs in `.shots/` (not committed), taken from a demo
installation served as `http://checkin.example.com` (Chrome resolving the name to `127.0.0.1:8000` and treating it as a
secure context, so the passkey buttons show): ten people of an imaginary organisation with their second factors, the
six products of the family plus Grafana as applications with their roles, two weeks of sign-ins and tokens, a password
spray that locked an account and blocked an address, and a sign-in reported as *not me*. `email-new-sign-in` is the
mail of that sign-in, rendered with `(new NewSignIn($entry))->toMail($user)->render()`.

The pages of the branding (`admin-branding`, `admin-branding-access`, `login-branded`) show the same organisation once
it has made the installation its own — a name, a logo drawn for the purpose, its colours, a picture beside the form —
and `admin-application`, `admin-applications`, `admin-security`, `admin-security-configuration` and `profile` the same
people over `https://checkin.example.com`, with the configuration of a production installation.

A clip is a list of shots in `clips.php`. `cam` is `[scale, focus x, focus y]` and `cur` is `[x, y]`, fractions of the
screenshot: when a picture is taken again and its layout moved, check the clips that use it.

## Videos

The explainers and demos of the site (`docs/video/`) are rendered from `videos/`: see [videos/README.md](videos/README.md). The product sections of the home page (videos, security & GDPR, who it is for, works with) are the `mk_*()` helpers of `helpers.php`; `docs_clip()` adds the interactive clip of a page of the docs at its end.
