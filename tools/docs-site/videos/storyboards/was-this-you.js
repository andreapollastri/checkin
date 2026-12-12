/* Checkin security: a stolen password at 3 a.m., and everything that stands in its way. */
const S = (n) => '/docs/img/shots/' + n + '.webp';
boot({
  scenes: [
    { d: 4.6, draw(t) {
      titleCard(t, 'Security · GDPR · ownership', 'Someone has a password. Now what?', { sub: 'what stands between a leaked password and your apps', ul: 'Now what?', size: 62 });
    } },
    { d: 8.6, draw(t) {
      moon(110, 120, .6, { p: P(t, .1, .5) });
      text('03:12', 110, 210, { font: F.title(28, 800), align: 'center', p: P(t, .3, .8) });
      thief(130, 330, .8, { p: P(t, .4, .9) });
      const map = screen(320, 70, 900, 470, { p: P(t, .6, 1.1), img: S('admin-security'), url: 'checkin.example.com/admin/security', focus: [.6, .46, 1.45], k: P(t, 1.3, 2.4) });
      if (t > 2.6) { const [x, y] = map(.56, .46); ring(x, y, 340, 80, { p: P(t, 2.6, 3.4), c: C.red }); }
      caption('Wrong passwords lock the account or the address — twice as long each time.', t, .9, 8.6, { hl: 'twice as long each time.', size: 29 });
    } },
    { d: 8.0, draw(t) {
      const map = screen(60, 70, 760, 490, { p: P(t, .1, .5), img: S('two-factor-challenge'), url: 'checkin.example.com/two-factor', focus: [.24, .5, 1.7], k: P(t, .8, 1.9) });
      if (t > 2.2) { const [x, y] = map(.24, .53); ring(x, y, 180, 40, { p: P(t, 2.2, 2.9), c: C.limeInk }); }
      thief(1030, 230, .9, { p: P(t, 2.6, 3.1), mood: 'worried' });
      text('the right password', 1030, 420, { font: F.hand(32), align: 'center', p: P(t, 3.2, 3.8, E.lin) });
      text('is not enough', 1030, 460, { font: F.hand(32), align: 'center', c: C.red, p: P(t, 3.6, 4.2, E.lin) });
      caption('Even with the right password, the second factor is still missing.', t, .9, 8.0, { hl: 'the second factor', size: 31 });
    } },
    { d: 8.6, draw(t) {
      const map = screen(60, 70, 760, 490, { p: P(t, .1, .5), img: S('email-new-sign-in'), url: 'mail · New sign-in to your account', focus: [.5, .42, 1.5], k: P(t, .8, 1.9) });
      if (t > 2.2) { const [x, y] = map(.5, .475); ring(x, y, 120, 36, { p: P(t, 2.2, 2.9), c: C.red }); }
      person(1030, 210, .85, { p: P(t, 2.4, 2.9), hair: 'long', shirt: C.pink, mood: 'wow', hairC: C.skin3 });
      const st = ['signed out everywhere', 'a link for a new password', 'the administrators told'];
      st.forEach((l, i) => chip(1030, 390 + i * 60, l, { p: P(t, 3.4 + i * .4, 3.8 + i * .4), align: 'center', size: 20, fill: C.limeSoft, icon: 'check' }));
      caption('A sign-in from somewhere new? One click on “This was not me”.', t, .9, 8.6, { hl: '“This was not me”.', size: 31 });
    } },
    { d: 8.6, draw(t) {
      const map = screen(60, 70, 760, 490, { p: P(t, .1, .5), img: S('audit'), url: 'checkin.example.com/admin/audit', focus: [.55, .45, 1.4], k: P(t, .8, 1.9) });
      note(870, 120, 360, 110, ['every sign-in, failure,', 'lock and token'], { p: P(t, 2.2, 2.7), rot: .03 });
      note(880, 280, 340, 110, ['kept 365 days,', 'addresses shortened'], { p: P(t, 3.2, 3.7), rot: -.03, fill: C.limeSoft });
      note(870, 430, 360, 100, ['a deleted account leaves', 'only a pseudonym'], { p: P(t, 4.2, 4.7), rot: .02, fill: C.cyanSoft });
      caption('An audit log for the auditor, kept the way the GDPR asks.', t, .9, 8.6, { hl: 'the way the GDPR asks.', size: 31 });
    } },
    { d: 7.2, draw(t) {
      const cols = [['your identity provider', () => house(250, 260, 1.4, { p: P(t, .2, .7), roof: C.lime }), 'on your server, not a SaaS'], ['your people', () => { for (let i = 0; i < 3; i++) person(580 + i * 60, 250, .42, { p: P(t, .6 + i * .15, 1.0 + i * .15), hair: ['bun', 'short', 'curly'][i], shirt: [C.pink, C.cyan, C.amber][i] }); }, 'no profile sold, no tracking'], ['your rules', () => shield(1030, 250, .9, { p: P(t, 1.0, 1.5) }), 'second factor for admins or everyone']];
      cols.forEach(([h, draw, sub], i) => { draw(); text(h, 250 + i * 390, 420, { font: F.title(30, 800), align: 'center', p: P(t, .5 + i * .4, 1.0 + i * .4) }); text(sub, 250 + i * 390, 465, { font: F.hand(30), align: 'center', c: C.ink2, p: P(t, .9 + i * .4, 1.6 + i * .4, E.lin) }); });
      caption('The keys to every app, kept on a server you own.', t, .9, 7.2, { hl: 'a server you own.' });
    } },
    { d: 5.6, draw(t) { endCard(t, 'Your identities stay home.', 'open source · MIT · OpenID Connect', { size: 56, ul: 'stay home.' }); } },
  ],
}, [S('admin-security'), S('two-factor-challenge'), S('email-new-sign-in'), S('audit')]);
