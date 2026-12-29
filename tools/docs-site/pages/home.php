<?php

$faq = [
    ['Is Checkin free?', 'Yes. Checkin is open source under the MIT license. Install it on your own server, for as many people and applications as you like: no price per user, no plan to outgrow.'],
    ['Which applications can sign in with it?', 'The products of the family — Boogle, Hackly, Hub, IndieStats, Johnny, Newsletter, Studio — out of the box: <em>Single sign-on → Add provider → Checkin</em>. Any other Laravel app with the <a href="https://github.com/andreapollastri/checkin-client">checkin-client</a> package. And any tool that speaks OpenID Connect: Grafana, Portainer, Gitea and Forgejo, Nextcloud, Proxmox, Outline, MinIO. <a href="/docs/examples/">How to connect each one, ready to copy</a>.'],
    ['What does a person need to sign in?', 'A passkey alone — Touch ID, Face ID, Windows Hello, an Android phone, a YubiKey — or a password plus a second factor: the authenticator app, a passkey of the same account, or a six-digit code by email. Administrators must have a second factor; you can ask it of everyone with one setting.'],
    ['What happens when someone tries passwords?', 'Every wrong password, code or passkey counts, per account and per address. Past the threshold the account is locked — even against the right password — or the address is blocked, and every new lock lasts twice as long. The person and the administrators get an email; <a href="/docs/administration/">Administration → Security</a> shows the locks and lifts them.'],
    ['How do roles reach my applications?', 'You give each person their roles in each application on Checkin — or default roles to everyone. They travel in the <code>roles</code> claim; the application maps them onto its own roles at every sign-in. <a href="/docs/roles/">Roles, step by step</a>.'],
    ['Is it ready for the GDPR?', 'It runs on your server and sends nothing anywhere. The audit log keeps what the GDPR asks of a security log and nothing more: entries are deleted after 365 days, addresses can be shortened, secrets never reach it, and a deleted account leaves only a pseudonym behind.'],
    ['SAML?', 'No: OpenID Connect only, which every modern self-hosted tool speaks. The <a href="/docs/architecture/">design decisions</a> say why, and what it would take.'],
];

return [
    'path' => '/',
    'title' => 'Checkin — One account for every application',
    'seo_title' => 'Checkin — Self-hosted single sign-on with passkeys, for Laravel',
    'description' => 'Checkin is an open-source, self-hosted identity portal built with Laravel: passkeys, authenticator apps and codes by email in front, OpenID Connect behind, roles per application, brute-force protection, security emails and an audit log.',
    'layout' => 'home',
    'og' => ['title' => 'One account. {Every app.}', 'kicker' => 'Single sign-on you host yourself'],
    'faq' => $faq,
    'body' => function () use ($faq) { ?>

<section class="hero">
  <div class="wrap hero-in">
    <a class="pill" href="/docs/"><b>v<?= e(VERSION) ?></b><span>Passkeys, second factors and single sign-on for the whole family</span><?= icon('arrow') ?></a>
    <h1>One account.<span class="line2"><span class="mark draw">Every app.</span></span></h1>
    <p class="lede">Checkin is <strong>the sign-in of your organisation</strong>, on your own server: one account per person, a <strong>passkey or a second factor</strong> in front, <strong>OpenID Connect</strong> behind — for the products of the family, your Laravel apps and every tool that speaks it. With the roles each person has in each application.</p>
    <div class="hero-cta">
      <a class="btn btn-primary" href="/docs/installation/">Install Checkin <?= icon('arrow') ?></a>
      <a class="btn btn-ghost" href="#tour" data-play-clips="tour"><?= icon('play') ?> Watch it work</a>
    </div>
    <div class="install-wrap">
      <?= install(INSTALL, 'install-hero') ?>
      <div class="install-note hand" aria-hidden="true">then connect your first app<?= scribble(3) ?></div>
    </div>
    <p class="tagline">Sign in once. <strong>With a passkey. Everywhere.</strong></p>
  </div>

  <div class="wrap">
    <div class="showcase reveal">
      <?= str_replace('<div class="clips" data-clips>', '<div class="clips" data-clips id="tour">', clips(['signin', 'launch', 'watch', 'admin'])) ?>
      <div class="annot annot-l" aria-hidden="true">real screens, in motion<?= scribble(2) ?></div>
    </div>
    <div class="agents">
      Signs you in to
      <ul><li>Studio</li><li>Boogle</li><li>Hackly</li><li>IndieStats</li><li>Newsletter</li><li>Johnny</li><li>Hub</li><li>Grafana</li><li>Gitea</li><li>any OpenID Connect app</li></ul>
    </div>
  </div>
</section>

<section class="section section-alt">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Why</span>
      <h2>Every app with its own password<br>is one more door to watch.</h2>
      <p>A team that runs a handful of tools ends up with a handful of accounts per person, each with its own password, its own second factor — or none — and nobody who knows who signed in where. Checkin is one door: the sign-in happens there, once, the way you decide, and every application trusts it.</p>
    </div>
    <div class="trio">
      <div class="card reveal">
        <div class="was">“another password to remember?”</div>
        <h3>One account</h3>
        <p>People sign in once and open every application they may use from the launcher. Leaving the company is one suspension, not ten.</p>
      </div>
      <div class="card reveal">
        <div class="was">“what if the password leaks?”</div>
        <h3>A second factor, always</h3>
        <p>A passkey, an authenticator app or a code by email after the password — required of administrators, or of everyone. Applications can check it in the token.</p>
      </div>
      <div class="card reveal">
        <div class="was">“was that really me?”</div>
        <h3>They hear of it</h3>
        <p>A sign-in from a new browser, a locked account: an email with a “this was not me” link that closes every session at once.</p>
      </div>
    </div>
  </div>
</section>

<?= mk_videos(['Watch', 'Checkin, <span class="mark">in a minute</span>', 'A hand-drawn explainer, then the real portal at work. Pick one, sound on.'], ['what-is-checkin', 'demo-panel']) ?>

<section class="section">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">01 — Signing in</span>
        <h2>The second factor people already carry</h2>
        <p>Passkeys and security keys sign in without a password at all, and stand as a second factor after one. The authenticator app works with a QR code and recovery codes; codes by email cover the day the phone stays at home. Each person picks; you decide who must have one.</p>
        <ul class="ticks">
          <li><strong>Passkeys</strong> — Touch ID, Face ID, Windows Hello, Android, YubiKey</li>
          <li><strong>Authenticator app</strong> — any TOTP app, with recovery codes</li>
          <li><strong>Codes by email</strong> — six digits, ten minutes, this browser only</li>
          <li><strong>Google, GitHub, Microsoft</strong> — optional, for existing accounts</li>
        </ul>
        <a class="more" href="/docs/security/">Signing in and security <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <?= shot('two-factor-challenge', 'The second step of a sign-in: a passkey or a security key, the code of the authenticator app, or a code by email', ['bare' => true]) ?>
        <div class="media-note" style="left:-30px;bottom:-70px" aria-hidden="true">three ways, one account<?= scribble(1) ?></div>
      </div>
    </div>
  </div>
</section>

<section class="section section-alt">
  <div class="wrap">
    <div class="feature flip">
      <div class="feature-text reveal">
        <span class="eyebrow">02 — Single sign-on</span>
        <h2>Standard OpenID Connect, honest tokens</h2>
        <p>Authorization code with PKCE, discovery, JWKS, UserInfo and logout: any client that speaks OpenID Connect signs people in with Checkin. The ID token says who they are, how they proved it — <code>amr</code> and <code>acr</code> of the sign-in really made — and the roles they have in that application.</p>
        <ul class="ticks">
          <li>RS256 tokens with <code>nonce</code>, <code>at_hash</code>, <code>auth_time</code></li>
          <li>Open to everyone, or to the people you assign</li>
          <li>A consent screen for tools other people run</li>
        </ul>
        <a class="more" href="/docs/oidc/">The OpenID Connect reference <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <?= term([
            ['c' => 'curl -s https://checkin.example.com/.well-known/openid-configuration | jq .issuer'],
            ['o' => [['"https://checkin.example.com"', 'lime']], 'd' => 500],
            ['wait' => 400],
            ['c' => 'jwt decode $ID_TOKEN'],
            ['o' => [['{', 'dim']], 'd' => 500],
            ['o' => [['  "sub": ', 'dim'], ['"1d6d4b04-85f0-4c4e-9a1f-…"', 'lime'], [',', 'dim']], 'd' => 120],
            ['o' => [['  "aud": ', 'dim'], ['"23687a71-747b-5aab-…"', 'lime'], [',', 'dim']], 'd' => 120],
            ['o' => [['  "email": ', 'dim'], ['"andrea@example.com"', 'lime'], [',', 'dim']], 'd' => 120],
            ['o' => [['  "amr": ', 'dim'], ['["hwk", "mfa"]', 'key'], [',', 'dim']], 'd' => 120],
            ['o' => [['  "acr": ', 'dim'], ['"urn:checkin:mfa"', 'key'], [',', 'dim']], 'd' => 120],
            ['o' => [['  "roles": ', 'dim'], ['["admin"]', 'key']], 'd' => 120],
            ['o' => [['}', 'dim']], 'd' => 120],
        ], ['title' => 'checkin — an ID token', 'prompt' => '~$']) ?>
      </div>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="feature">
      <div class="feature-text reveal">
        <span class="eyebrow">03 — Roles</span>
        <h2>Who is what, in every application</h2>
        <p>Give each application its default roles, and each person their own: <code>admin</code> here, <code>pm</code> there, nothing at all somewhere else. They travel in the <code>roles</code> claim, and the products of the family map them onto theirs at every sign-in — the last administrator is never demoted.</p>
        <ul class="ticks">
          <li>Studio: admin, pm, dev, client — Boogle and Hub: admin, member</li>
          <li>IndieStats: admin, base — Newsletter: Administrator, Manager, Editor, Analyst</li>
          <li>Grafana and friends: one line of role mapping</li>
        </ul>
        <a class="more" href="/docs/roles/">Roles, step by step <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <?= shot('admin-application', 'An application in Checkin: its client id, discovery URL, launch and redirect addresses, who can sign in, and the roles of each person', ['bare' => true]) ?>
        <div class="media-note" style="left:-30px;bottom:-70px" aria-hidden="true">dev for everyone, admin for one<?= scribble(1) ?></div>
      </div>
    </div>
  </div>
</section>

<section class="section section-alt">
  <div class="wrap">
    <div class="feature flip">
      <div class="feature-text reveal">
        <span class="eyebrow">04 — Brute force</span>
        <h2>Locks that grow, emails that arrive</h2>
        <p>Wrong passwords, codes and passkeys are counted per account and per address. Past the threshold the account is locked — even against the right password — or the address is blocked, and every new lock within a day lasts twice as long. Rate limits sit in front of every step.</p>
        <ul class="ticks">
          <li>New device or place: an email with “this was not me”</li>
          <li>One click signs out everywhere, tokens included</li>
          <li>Administrators hear of every lock and report</li>
        </ul>
        <a class="more" href="/docs/security/">How the protection works <?= icon('arrow') ?></a>
      </div>
      <div class="feature-media reveal">
        <?= shot('admin-security', 'Administration, Security: the accounts locked and the addresses blocked right now, failed attempts by address, sign-ins reported as not theirs', ['bare' => true]) ?>
      </div>
    </div>
  </div>
</section>

<section class="section" id="screens">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">05 — The interface</span>
      <h2>For people, and for the people who run it</h2>
      <p>One interface: the launcher and the security settings for everyone, the administration for administrators, in the same sidebar — light or dark.</p>
    </div>
    <?php $tour = [
        ['dashboard', 'Launcher', 'The applications a person may open: one click, and they are in.'],
        ['security-activity', 'Activity', 'Codes by email and the recent sign-ins of the account, each with “Not me”.'],
        ['admin-people', 'People', 'Roles, second factors, applications, last sign-in, suspension.'],
        ['audit', 'Audit log', 'Every sign-in, failure, lock and token, and what administrators changed — filtered, exported.'],
        ['consent', 'Consent', 'What an application will know, asked once, for the tools other people run.'],
        ['dashboard-dark', 'Dark', 'Light, dark, or the system’s.'],
    ]; ?>
    <div class="tour-tabs" role="tablist" aria-label="The interface" data-tabs>
      <?php foreach ($tour as $i => [$n, $label]): ?><button type="button" role="tab" id="tab-<?= $n ?>" aria-controls="panel-<?= $n ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" tabindex="<?= $i === 0 ? '0' : '-1' ?>"><?= e($label) ?></button><?php endforeach ?>
    </div>
    <?php foreach ($tour as $i => [$n, $label, $text]): ?>
      <div class="tour-panel" role="tabpanel" id="panel-<?= $n ?>" aria-labelledby="tab-<?= $n ?>"<?= $i === 0 ? '' : ' hidden' ?>>
        <?= shot($n, 'The '.$label.' screen of Checkin', ['bare' => true, 'sizes' => '(max-width: 1200px) 100vw, 1150px']) ?>
        <p><?= e($text) ?></p>
      </div>
    <?php endforeach ?>
  </div>
</section>

<?= mk_trust(['Security · GDPR · ownership', 'The keys to every app.<br>Keep them at home.', 'An identity provider knows who your people are, where they sign in from and which applications they use. A hosted one keeps all of it on its servers and bills you per user. Checkin keeps it in your database, on your server, under your rules.'], [
    ['server', 'You own the identities', 'Accounts, passkeys, second factors and every sign-in live in your database. No identity vendor in between, no price per user.', ['Self-hosted, MIT licence', 'No seats, no monthly-active-user bill', 'Your mailer for every email']],
    ['scale', 'GDPR by design', 'Less personal data, kept for less time, shown to fewer applications — and every change on the record.', ['Audit log deleted after 365 days', 'Addresses can be shortened', 'A deleted account leaves only a pseudonym', 'Every person downloads their own data', 'Untrusted apps ask for consent first']],
    ['shield', 'Secure by default', 'A leaked password opens nothing, and every update can be undone.', ['Passkeys, authenticator app or email codes', 'Locks that double for accounts and addresses', '“This was not me” signs out everywhere', 'An audit log that shows if it was touched', 'Updates with a backup and a rollback']],
], 'was-this-you') ?>

<?= mk_audiences(['Built for', 'One account,<br>four ways to use it', 'From a team of five to the tools of every customer: Checkin has no seats, no per-user price and no plan to outgrow.'], [
    ['code', 'Developers', 'Add sign-in, a second factor and roles to a Laravel app without writing any of them.', ['checkin-client package and Filament plugin', 'Roles in the token, mapped by your app', 'amr and acr to ask for a second factor']],
    ['building', 'Agencies', 'One account per person for every tool of the agency — and one switch when someone leaves.', ['Studio, Boogle, Hackly, Newsletter, Hub built in', 'Clients only in the apps you assign', 'Their own role in each application', 'Your name, colours and domain on the sign-in']],
    ['cloud', 'Hosting providers', 'Put one sign-in in front of the panels and dashboards you run for your customers, on your own infrastructure.', ['Standard OpenID Connect, PKCE, RS256', 'Grafana, Gitea, Nextcloud, Portainer, Proxmox', 'Applications from the shell with checkin:client', 'White-label: name, colours, typeface, domain']],
    ['server', 'Sysadmins & IT', 'The sign-in of every internal tool in one place, with the evidence an auditor asks for.', ['Second factor for admins or everyone', 'Audit log with filters and CSV export', 'Controls mapped to GDPR, NIS2, SOC 2, ISO 27001', 'Nightly self-updates with a way back']],
]) ?>

<?= mk_family(['Works with', 'Part of a family of tools<br>you host yourself', 'The products of the family sign in with Checkin out of the box — a preset, a client id and the roles claim.'], [
    ['Studio', 'https://studio.web.ap.it/docs/single-sign-on/', 'Studio has a Checkin preset: people sign in with their Checkin account, and the roles you give them on Checkin become Administrator, PM, Developer or Client in Studio.', 'Single sign-on in Studio'],
    ['Boogle, Hackly, Hub, Newsletter, IndieStats, Johnny', '/docs/examples/', 'Every product of the family has single sign-on with a Checkin preset, and the seeder registers them all for local development with their own default role.', 'The family, product by product'],
    ['Your Laravel apps', '/docs/examples/#a-laravel-application', 'An application without single sign-on of its own takes the checkin-client package: the button, the callback, the account, and the roles of Checkin in a few lines of code.', 'A Laravel app, step by step'],
    ['Cipi', '/docs/deployment/#behind-cipi-nginx', 'Checkin deploys on a Cipi server like any Laravel app, and its self-updates recognise the releases of Cipi: a new release next to the running one, then the switch.', 'Checkin behind Cipi'],
]) ?>

<section class="section">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">And also</span>
      <h2>What running it needs</h2>
    </div>
    <div class="connectors">
      <?php foreach ([
          ['/docs/integration/', 'link', 'The family, built in', 'Boogle, Hackly, Hub, IndieStats, Johnny, Newsletter, Studio'],
          ['/docs/examples/', 'code', 'Examples to copy', 'Boogle, Studio, Hub, Filament, Grafana'],
          ['/docs/social-login/', 'globe', 'Google, GitHub, Microsoft', 'Optional, for accounts that already exist'],
          ['/docs/access/', 'lock', 'Who can sign in where', 'Everyone, or the people assigned'],
          ['/docs/administration/', 'activity', 'Audit log', 'Kept the way the GDPR asks, exported as CSV'],
          ['/docs/security/', 'mail', 'Security emails', 'New devices, locks, “this was not me”'],
          ['/docs/branding/', 'globe', 'Branding', 'Your name, logo, colours, picture, domain — and who may have an account'],
          ['/docs/compliance/', 'shield', 'Compliance', 'GDPR, NIS2, SOC 2, ISO/IEC 27001: controls and evidence'],
          ['/docs/updates/', 'refresh', 'Self-updates', 'Nightly, with a backup and a way back'],
          ['/docs/commands/', 'terminal', 'Artisan commands', 'Administrators and applications from the shell'],
          ['/docs/production/', 'server', 'Production', 'HTTPS, the keys, the scheduler — and Cipi'],
      ] as [$href, $i, $n, $t]): ?>
        <a class="connector reveal" href="<?= $href ?>"><?= icon($i) ?><span><b><?= e($n) ?></b><span><?= e($t) ?></span></span></a>
      <?php endforeach ?>
    </div>
  </div>
</section>

<section class="section section-alt" id="quickstart">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Quickstart</span>
      <h2>Five steps, a few minutes</h2>
      <p>Clone it, set it up, make the signing keys and the first administrator — then connect your first application.</p>
    </div>
    <?= install_player() ?>
    <p style="text-align:center;margin-top:44px"><a class="btn btn-primary" href="/docs/installation/">Read the full guide <?= icon('arrow') ?></a></p>
  </div>
</section>

<section class="section" id="questions">
  <div class="wrap">
    <div class="section-head reveal"><span class="eyebrow">Questions</span><h2>Asked before installing</h2></div>
    <div class="faq">
      <?php foreach ($faq as [$q, $a]): ?><details><summary><?= e($q) ?></summary><p><?= $a ?></p></details><?php endforeach ?>
    </div>
  </div>
</section>

<section class="cta-band">
  <svg class="sketch-ring" viewBox="0 0 100 100" aria-hidden="true"><path d="M50 4C76 3 97 22 96 50S74 97 48 96 3 76 4 49 26 5 52 6" fill="none" stroke="currentColor" stroke-width=".9" stroke-linecap="round"/></svg>
  <?= logo() ?>
  <h2>One account. Every app.</h2>
  <p>Open source, MIT. One Laravel app, your server, your people.</p>
  <div style="margin-top:32px"><?= install(INSTALL, 'install-cta') ?></div>
  <div class="hero-cta"><a class="btn btn-primary" href="/docs/installation/">Get started <?= icon('arrow') ?></a><a class="btn btn-ghost" href="<?= REPO ?>"><?= icon('github') ?> Star on GitHub</a></div>
</section>
<?php },
];
