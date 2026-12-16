// node tools/demo/shots.mjs spec.json → عکس صفحه‌ها (دسکتاپ/موبایل، روشن/تیره) + گزارش خطای JS/شبکه
import chromium from '@sparticuz/chromium'; import { chromium as pw } from 'playwright-core'; import fs from 'fs'; import { execSync } from 'child_process';
const spec = JSON.parse(fs.readFileSync(process.argv[2], 'utf8')); const base = 'http://127.0.0.1:8099';
const exe = await chromium.executablePath(); let b = await pw.launch({ executablePath: exe, args: chromium.args, headless: true });
const cookies = {}; const sess = (r) => cookies[r] ??= execSync(`php tools/demo/session.php ${r}`, { cwd: process.env.CY_ROOT }).toString().trim().split('=');
const problems = [];
for (const s of spec) {
  const vp = s.vp === 'm' ? { width: 390, height: 1300 } : { width: 1366, height: 1100 };
  if (!b.isConnected()) b = await pw.launch({ executablePath: exe, args: chromium.args, headless: true });
  const ctx = await b.newContext({ viewport: vp, locale: 'fa-IR', colorScheme: s.theme === 'dark' ? 'dark' : 'light' });
  const ck = [{ name: 'cy_mode', value: s.theme, domain: '127.0.0.1', path: '/' }];
  if (s.role !== 'guest') { const [n, v] = sess(s.role); ck.push({ name: n, value: v, domain: '127.0.0.1', path: '/' }); }
  await ctx.addCookies(ck);
  const p = await ctx.newPage(); const errs = [];
  p.on('pageerror', (e) => errs.push('JS: ' + e.message.slice(0, 120)));
  p.on('console', (m) => { if (m.type() === 'error') errs.push('console: ' + m.text().slice(0, 120)); });
  p.on('response', (r) => { if (r.status() >= 400) errs.push(`HTTP ${r.status()} ${r.url().replace(base, '')}`); });
  try { await p.goto(base + s.path, { waitUntil: 'networkidle', timeout: 25000 }); await p.waitForTimeout(500); } catch (e) { errs.push('NAV: ' + e.message.slice(0, 100)); }
  try { await p.screenshot({ path: `/tmp/shots/${s.name}.png`, fullPage: false }); } catch (e) { errs.push('SHOT: ' + e.message.slice(0, 80)); }
  const title = await p.title().catch(() => ''); const url = p.url().replace(base, '');
  problems.push(`${s.name}: ${url} «${title}» ${errs.length ? '\n    ' + [...new Set(errs)].join('\n    ') : 'OK'}`);
  await ctx.close();
}
try { await b.close(); } catch (e) {} console.log(problems.join('\n'));
