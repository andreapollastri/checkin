/* Product demo: the real portal, from a passkey to the audit log */
bootDemo({
  "kicker": "Demo · Web portal",
  "title": "Sign in once, open everything",
  "sub": "The real portal, on the demo data: about a minute.",
  "cta": "checkin.web.ap.it/docs/installation",
  "points": ["Passkeys and a second factor for everyone", "Every app one click away, with its roles", "Locks, alerts and an audit log"],
  "chapters": [
    { "clip": "signin", "label": "Sign in, safely", "sub": "A passkey, or a second factor", "short": "Sign in", "pick": [0, 1, 3, 5],
      "caps": ["One sign-in page for every application of the organisation.", "A passkey — Touch ID, Face ID, a YubiKey — and no password at all.", "After a password, the second factor: the authenticator app…", "…or a six-digit code by email, when the phone is not at hand."] },
    { "clip": "launch", "label": "Every application", "sub": "The launcher, the consent, the roles", "short": "Launch", "pick": [0, 1, 2, 4],
      "caps": ["The launcher: the applications this person may open, and nothing else.", "One click: Studio signs them in — no second password, no second factor.", "A tool someone else runs asks first, once: what it will know about you.", "Roles per application: a default for everyone, and each person’s own."] },
    { "clip": "watch", "label": "Was this you?", "sub": "Emails, locks, “this was not me”", "short": "Alerts", "pick": [0, 1, 2, 3],
      "caps": ["A sign-in from a browser or a place not seen lately: the person hears of it.", "One click on “This was not me”…", "…signs the account out everywhere and sends a link for a new password.", "Wrong passwords lock the account, or the address: twice as long every time."] },
    { "clip": "admin", "label": "Run it", "sub": "People, second factors, the audit log", "short": "Admin", "pick": [0, 1, 2, 3],
      "caps": ["The overview: people, applications, sign-ins, who has no second factor yet.", "People: their role, their second factors, the apps they use, a suspension.", "The audit log: every sign-in, failure, lock, token — and what administrators changed.", "Filter it, export it. Kept 365 days; a deleted account leaves only a pseudonym."] }
  ]
});
