/* What is Checkin? Seven apps, seven passwords — then one account, a passkey and a launcher. */
const S = (n) => '/docs/img/shots/' + n + '.webp';
boot({
  scenes: [
    { d: 5.2, draw(t) {
      brandMark(640, 230, 2.2, { p: P(t, .2, 1.0, E.lin) });
      heading('Meet Checkin.', 640, 420, t, .9, { size: 92 });
      text('one account, a passkey, and every application of your team', 640, 492, { font: F.hand(40), align: 'center', c: C.ink2, p: P(t, 1.8, 3.0, E.lin) });
    } },
    { d: 8.2, draw(t) {
      person(170, 260, 1.0, { p: P(t, .1, .6), hair: 'short', shirt: C.cyan, mood: t > 3.4 ? 'worried' : 'happy', sweat: t > 4.2 });
      text('Luca, first day', 170, 450, { font: F.hand(32), align: 'center', p: P(t, .5, 1.1, E.lin) });
      const apps = ['Studio', 'Boogle', 'Hackly', 'Newsletter', 'IndieStats', 'Johnny', 'Grafana'];
      apps.forEach((a, i) => note(380 + (i % 4) * 215, 90 + Math.floor(i / 4) * 200, 195, 150, [a, 'password: ?', '2FA: ?'], { p: P(t, .8 + i * .3, 1.2 + i * .3), rot: (i % 2 ? .04 : -.035), fill: [C.amberSoft, C.limeSoft, C.cyanSoft, C.blueSoft][i % 4], size: 26 }));
      text('…and on his last day, who closes all seven?', 860, 540, { font: F.hand(32), align: 'center', c: C.red, p: P(t, 4.6, 5.4, E.lin) });
      caption('Every app its own account. Every person a pile of passwords.', t, .9, 8.2, { hl: 'a pile of passwords.', size: 31 });
    } },
    { d: 8.4, draw(t) {
      const map = screen(60, 70, 760, 490, { p: P(t, .1, .5), img: S('login'), url: 'checkin.example.com/login', focus: [.24, .34, 1.8], k: P(t, .8, 1.9) });
      if (t > 2.2) { const [x, y] = map(.24, .316); ring(x, y, 190, 34, { p: P(t, 2.2, 2.9), c: C.limeInk }); }
      note(870, 130, 360, 110, ['Touch ID, Face ID,', 'a YubiKey'], { p: P(t, 2.8, 3.3), rot: .03 });
      note(880, 290, 340, 110, ['no password', 'to steal or forget'], { p: P(t, 3.8, 4.3), rot: -.03, fill: C.limeSoft });
      note(870, 440, 360, 90, ['or Google · GitHub · Microsoft'], { p: P(t, 4.8, 5.3), rot: .02, fill: C.cyanSoft });
      caption('One sign-in page for the whole team — with a passkey.', t, .9, 8.4, { hl: 'with a passkey.' });
    } },
    { d: 8.4, draw(t) {
      const map = screen(60, 70, 760, 490, { p: P(t, .1, .5), img: S('dashboard'), url: 'checkin.example.com/dashboard', focus: [.6, .3, 1.35], k: P(t, .8, 1.9) });
      if (t > 2.2) { const [x, y] = map(.32, .25); ring(x, y, 120, 34, { p: P(t, 2.2, 2.8), c: C.limeInk }); }
      const fly = P(t, 3.0, 4.0, E.inOut);
      if (t > 3.0) key(lerp(560, 960, fly), lerp(300, 260, fly) - Math.sin(fly * Math.PI) * 60, .7, { fill: C.lime });
      browser(880, 160, 380, 220, { p: P(t, 3.6, 4.1), url: 'studio.example.com' });
      chip(1065, 300, 'signed in as Luca', { p: P(t, 4.3, 4.7), align: 'center', size: 20, fill: C.limeSoft, icon: 'check' });
      text('no second password, no second 2FA', 1065, 450, { font: F.hand(30), align: 'center', c: C.ink2, p: P(t, 4.8, 5.5, E.lin) });
      caption('Then every app is one click away — already signed in.', t, .9, 8.4, { hl: 'already signed in.' });
    } },
    { d: 8.4, draw(t) {
      const map = screen(60, 70, 760, 490, { p: P(t, .1, .5), img: S('admin-application'), url: 'checkin.example.com/admin/applications/studio', focus: [.82, .78, 1.6], k: P(t, .8, 1.9) });
      if (t > 2.2) { const [x, y] = map(.84, .88); ring(x, y, 150, 70, { p: P(t, 2.2, 2.9), c: C.limeInk }); }
      const r = [['Boogle', 'admin'], ['Studio', 'pm'], ['Newsletter', 'editor'], ['Grafana', 'viewer']];
      r.forEach(([a, role], i) => { chip(950, 160 + i * 76, a, { p: P(t, 2.6 + i * .35, 3.0 + i * .35), align: 'center', size: 22, fill: C.card }); chip(1130, 160 + i * 76, role, { p: P(t, 2.8 + i * .35, 3.2 + i * .35), align: 'center', size: 20, font: F.mono(19, 700), fill: C.limeSoft }); });
      text('in the roles claim of the token', 1040, 490, { font: F.hand(30), align: 'center', c: C.ink2, p: P(t, 4.4, 5.1, E.lin) });
      caption('A role per application, set once on Checkin, mapped by each app.', t, .9, 8.4, { hl: 'set once on Checkin', size: 31 });
    } },
    { d: 7.8, draw(t) {
      person(170, 250, 1.0, { p: P(t, .1, .6), hair: 'short', shirt: C.cyan, mood: 'flat' });
      text('Luca, last day', 170, 440, { font: F.hand(32), align: 'center', p: P(t, .4, 1.0, E.lin) });
      toggle(470, 260, 1 - P(t, 1.6, 2.1), { p: P(t, .8, 1.2), label: 'Active', font: F.title(28, 800) });
      const apps = ['Studio', 'Boogle', 'Hackly', 'Newsletter', 'IndieStats', 'Johnny', 'Grafana'];
      apps.forEach((a, i) => { const x = 820 + (i % 2) * 200, y = 120 + Math.floor(i / 2) * 100; chip(x, y, a, { p: P(t, .6 + i * .12, .9 + i * .12), align: 'center', size: 22, fill: C.card }); if (t > 2.4 + i * .15) cross(x + 70, y, .7, { p: P(t, 2.4 + i * .15, 2.8 + i * .15) }); });
      caption('Suspend once, and Checkin lets them into nothing.', t, .9, 7.8, { hl: 'Suspend once' });
    } },
    { d: 8.2, draw(t) {
      server(90, 160, 200, 230, { p: P(t, .1, .6), mood: 'happy' }); brandMark(190, 140, .55, { p: P(t, .5, .9) });
      text('OpenID Connect', 190, 450, { font: F.title(28, 800), align: 'center', p: P(t, .8, 1.3) });
      text('PKCE · RS256 ID tokens', 190, 490, { font: F.hand(30), align: 'center', c: C.ink2, p: P(t, 1.2, 1.9, E.lin) });
      const groups = [['the family, built in', ['Studio', 'Boogle', 'Hackly', 'Newsletter', 'IndieStats', 'Johnny']], ['any Laravel app', ['checkin-client', 'Filament plugin']], ['any OIDC tool', ['Grafana', 'Gitea', 'Nextcloud', 'Portainer']]];
      groups.forEach(([h, items], g) => { const y = 120 + g * 165; text(h, 380, y, { font: F.hand(34), p: P(t, 1.2 + g * .8, 1.8 + g * .8, E.lin) }); items.forEach((l, i) => chip(380 + i * 148 + (g === 1 ? i * 60 : 0), y + 50, l, { p: P(t, 1.5 + g * .8 + i * .12, 1.9 + g * .8 + i * .12), size: 18, fill: g === 0 ? C.limeSoft : C.card })); });
      caption('Standard OpenID Connect: the family, any Laravel app, Grafana, Gitea…', t, .9, 8.2, { hl: 'Standard OpenID Connect', size: 29 });
    } },
    { d: 6.8, draw(t) {
      const cols = [['on your server', () => house(250, 260, 1.4, { p: P(t, .2, .7), roof: C.lime }), 'identities never leave it'], ['passkeys first', () => key(640, 250, 1.2, { p: P(t, .6, 1.1), fill: C.lime }), 'and a second factor for everyone'], ['open source', () => doc(970, 160, 130, 170, { p: P(t, 1.0, 1.5), title: 'MIT', lines: 6 }), 'no seat, no per-user price']];
      cols.forEach(([h, draw, sub], i) => { draw(); text(h, 250 + i * 390, 420, { font: F.title(32, 800), align: 'center', p: P(t, .5 + i * .4, 1.0 + i * .4) }); text(sub, 250 + i * 390, 465, { font: F.hand(30), align: 'center', c: C.ink2, p: P(t, .9 + i * .4, 1.6 + i * .4, E.lin) }); });
      caption('Self-hosted, passkeys first, and no price per user.', t, .9, 6.8, { hl: 'no price per user.' });
    } },
    { d: 5.6, draw(t) { endCard(t, 'One account. Every app.', 'free and open source · self-hosted · OpenID Connect', { size: 58, ul: 'Every app.' }); } },
  ],
}, [S('login'), S('dashboard'), S('admin-application')]);
