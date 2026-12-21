// Browser-Tests: Chat als Besucher (Assistent, Übergabe), Antwort im Dashboard, Antwort kommt im Chat an.
// Screenshots (Desktop + Handy) als Artefakt.
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const BASE = process.env.BASE || 'http://127.0.0.1:8080';
const SHOTS = path.join(__dirname, 'shots');
fs.mkdirSync(SHOTS, { recursive: true });

let failed = 0;
const ok = (m) => console.log('  ok   ' + m);
const fail = (m) => { console.log('  FAIL ' + m); failed++; };
const shot = (page, name) => page.screenshot({ path: path.join(SHOTS, name + '.png') });

async function noConsent(page) {
  const nec = page.locator('#sgnl-consent button', { hasText: 'Nur notwendige' });
  if (await nec.count() && await nec.first().isVisible()) { await nec.first().click(); await page.waitForTimeout(200); }
}

(async () => {
  const browser = await chromium.launch();
  const errors = [];

  console.log('== Besucher');
  const vctx = await browser.newContext({ viewport: { width: 1400, height: 900 } });
  const v = await vctx.newPage();
  v.on('pageerror', e => errors.push(e.message));
  v.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errors.push(m.text()); });
  await v.goto(BASE + '/', { waitUntil: 'networkidle' });
  await noConsent(v);
  const launcher = v.locator('.sgnl-chat__launcher');
  (await launcher.isVisible()) ? ok('Chat-Knopf sichtbar') : fail('Chat-Knopf fehlt');
  (await v.locator('.sgnl-chat__disclaimer', { hasText: 'ohne Gewähr' }).count()) ? ok('Hinweis „KI, ohne Gewähr“ vorhanden') : fail('Hinweis „ohne Gewähr“ fehlt');
  const box = await launcher.boundingBox();
  box && box.x + box.width > 1300 ? ok('Chat-Knopf unten rechts') : fail('Chat-Knopf nicht rechts: ' + JSON.stringify(box));
  (await v.locator('#greylo-chatwoot').count()) ? fail('Chatwoot wird noch geladen') : ok('Kein Chatwoot');
  await shot(v, '01-startseite-knopf');
  await launcher.click();
  await v.waitForSelector('.sgnl-chat__panel:not([hidden])');
  await shot(v, '02-chat-formular');

  // Ohne E-Mail geht es nicht
  await v.fill('.sgnl-chat__start textarea[name=question]', 'Wann trainieren die Bambinis?');
  await v.click('.sgnl-chat__start button[type=submit]');
  (await v.locator('.sgnl-chat__error:not([hidden])').count()) ? ok('Ohne E-Mail: Hinweis') : fail('Ohne E-Mail kein Hinweis');

  await v.fill('.sgnl-chat__start input[name=name]', 'Erika Muster');
  await v.fill('.sgnl-chat__start input[name=email]', 'erika.e2e@example.org');
  await v.check('.sgnl-chat__start input[name=consent]');
  await v.click('.sgnl-chat__start button[type=submit]');
  await v.waitForSelector('.sgnl-chat__msg--bot .sgnl-chat__sources a', { timeout: 15000 }).then(() => ok('Assistent antwortet mit Quelle'), () => fail('Keine Antwort des Assistenten'));
  await v.waitForTimeout(300);
  await shot(v, '03-chat-antwort-assistent');
  const sb = await v.locator('.sgnl-chat__send').boundingBox();
  sb && Math.abs(sb.width - sb.height) < 2 && sb.width <= 46 ? ok('Senden-Knopf ist rund') : fail('Senden-Knopf nicht rund: ' + JSON.stringify(sb));

  await v.fill('#sgnl-chat-input', 'Ich möchte mit einem Menschen sprechen');
  await v.keyboard.press('Enter');
  await v.waitForSelector('.sgnl-chat__offer button[data-act=handoff]', { timeout: 15000 }).then(() => ok('Übergabe wird angeboten'), () => fail('Keine Übergabe angeboten'));
  await shot(v, '04-chat-uebergabe-angebot');
  await v.click('.sgnl-chat__offer button[data-act=handoff]');
  await v.waitForSelector('.sgnl-chat__msg--system', { timeout: 10000 }).then(() => ok('Frage ist beim Team'), () => fail('Übergabe fehlgeschlagen'));
  (await v.locator('.sgnl-chat__status:not([hidden])').count()) ? ok('Hinweis „Beim Team“') : fail('Kein Hinweis „Beim Team“');
  await shot(v, '05-chat-beim-team');

  console.log('== Dashboard');
  const actx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const a = await actx.newPage();
  a.on('pageerror', e => errors.push('Dashboard: ' + e.message));
  await a.goto(BASE + '/wp-login.php');
  await a.fill('#user_login', 'admin');
  await a.fill('#user_pass', 'admin');
  await a.click('#wp-submit');
  await a.waitForLoadState('networkidle');
  await a.goto(BASE + '/wp-admin/admin.php?page=sgnl-chat', { waitUntil: 'networkidle' });
  const item = a.locator('.sgnl-ca__item', { hasText: 'Erika Muster' }).first();
  await item.waitFor({ timeout: 10000 }).then(() => ok('Gespräch steht in der Liste'), () => fail('Gespräch fehlt im Dashboard'));
  (await a.locator('#adminmenu .awaiting-mod').count()) ? ok('Zähler im Menü') : fail('Kein Zähler im Menü');
  await item.click();
  await a.waitForSelector('.sgnl-ca__reply textarea');
  await shot(a, '06-dashboard-gespraech');
  await a.fill('.sgnl-ca__reply textarea', 'Hallo Erika,\n**gerne** helfen wir dir weiter – schreib uns einfach, worum es geht.');
  await a.click('.sgnl-ca__reply button[type=submit]');
  await a.waitForSelector('.sgnl-ca__msg--agent', { timeout: 10000 }).then(() => ok('Antwort gespeichert'), () => fail('Antwort nicht gespeichert'));
  await shot(a, '07-dashboard-geantwortet');

  console.log('== Antwort kommt beim Besucher an');
  await v.waitForSelector('.sgnl-chat__msg--agent', { timeout: 15000 }).then(() => ok('Antwort erscheint live im Chat'), () => fail('Antwort kommt nicht im Chat an'));
  await shot(v, '08-chat-antwort-team');
  let mailOk = false;
  for (let i = 0; i < 20 && !mailOk; i++) {
    const mails = fs.existsSync('/tmp/sgnl-chat-mails.log') ? fs.readFileSync('/tmp/sgnl-chat-mails.log', 'utf8') : '';
    mailOk = mails.split('\n').some(l => l.includes('erika.e2e@example.org') && l.includes('Antwort von der SG Neptun'));
    if (!mailOk) await v.waitForTimeout(250);
  }
  mailOk ? ok('Antwort per E-Mail verschickt') : fail('Keine E-Mail an den Besucher');

  // Neu laden: Gespräch bleibt erhalten
  await v.reload({ waitUntil: 'networkidle' });
  await v.click('.sgnl-chat__launcher');
  await v.waitForSelector('.sgnl-chat__msg--agent', { timeout: 8000 }).then(() => ok('Gespräch bleibt nach dem Neuladen erhalten'), () => fail('Gespräch nach Neuladen weg'));

  console.log('== Handy');
  const mctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  const mp = await mctx.newPage();
  mp.on('pageerror', e => errors.push('Handy: ' + e.message));
  await mp.goto(BASE + '/', { waitUntil: 'networkidle' });
  await noConsent(mp);
  await shot(mp, '09-handy-knopf');
  await mp.click('.sgnl-chat__launcher');
  await mp.waitForSelector('.sgnl-chat__panel:not([hidden])');
  await mp.waitForFunction(() => document.querySelector('.sgnl-chat__panel').getAnimations().every(a => a.playState === 'finished'));
  const pb = await mp.locator('.sgnl-chat__panel').boundingBox();
  pb && pb.width >= 389 && pb.height >= 800 ? ok('Handy: Chat als Vollbild') : fail('Handy: kein Vollbild ' + JSON.stringify(pb));
  await shot(mp, '10-handy-formular');
  await mp.fill('.sgnl-chat__start textarea[name=question]', 'Wann trainieren die Bambinis?');
  await mp.fill('.sgnl-chat__start input[name=email]', 'handy@example.org');
  await mp.check('.sgnl-chat__start input[name=consent]');
  await mp.click('.sgnl-chat__start button[type=submit]');
  await mp.waitForSelector('.sgnl-chat__msg--bot .sgnl-chat__sources a', { timeout: 15000 }).catch(() => fail('Handy: keine Antwort'));
  await shot(mp, '11-handy-antwort');
  const overflow = await mp.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  overflow > 2 ? fail('Handy: Seite ' + overflow + 'px zu breit') : ok('Handy: nichts zu breit');

  errors.length ? fail('JS-Fehler: ' + errors.join(' | ')) : ok('Keine JS-Fehler');
  await browser.close();
  console.log('\n' + (failed ? failed + ' Browser-Prüfungen fehlgeschlagen.' : 'Alle Browser-Prüfungen bestanden.'));
  process.exit(failed ? 1 : 0);
})();
