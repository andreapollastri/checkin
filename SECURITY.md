# Security policy

Checkin is the sign-in in front of other applications: a weakness in it is a weakness in all of them. Reports are welcome, and credited if you wish.

## Reporting a weakness

**Privately, please** — not in a public issue, a discussion or a pull request.

Use GitHub's private vulnerability reporting: on [the repository](https://github.com/andreapollastri/checkin), **Security → Report a vulnerability**. It opens a conversation only you and the maintainer can read.

What helps:

- the version (`VERSION`, or Administration → Updates) and how it is installed;
- what you did, what happened and what you expected — a request, a few steps, a short script;
- what somebody could do with it, as far as you can tell.

## What to expect

- An answer saying the report was read, and then an assessment: confirmed or not, how serious, and what happens next.
- A fix in a release, as soon as it is ready and tested. The updater installs releases on the stable channel every night, so most installations have it within a day of the release.
- An entry under **Security** in the [changelog](CHANGELOG.md) that says what was wrong, with your name if you want it there.

Please give the fix the time to reach the installations before publishing the details.

## Supported versions

The latest release. Fixes are not backported: Checkin updates itself, and an installation kept on an old release on purpose is its administrator's to look after.

## In scope

Anything that lets somebody sign in as somebody else, reach an application they may not use, read or change what they should not, get past a second factor, a lock or a rate limit, or alter the audit log without it showing — in this repository and in the releases built from it.

Not in scope: the configuration of somebody's installation (report it to them: `/.well-known/security.txt`), weaknesses that need the server, the database or the application key already, and the applications that sign in with Checkin.

## Your own installation

`CHECKIN_SECURITY_CONTACT` publishes where *your* installation takes reports, at `/.well-known/security.txt` (RFC 9116). `php artisan checkin:security-check` reads its configuration as an auditor would; [docs/security.md](docs/security.md) says what protects it, and [docs/compliance.md](docs/compliance.md) what an auditor will ask.
