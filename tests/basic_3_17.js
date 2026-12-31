/* تست پایهٔ 3.17.0 (فقط Node، بدون وابستگی): node tests/basic_3_17.js
   جای تست‌های PHP و php -l را نمی‌گیرد. */
'use strict';
const fs = require('fs'), path = require('path'), vm = require('vm'), crypto = require('crypto'), assert = require('assert');
const { execFileSync } = require('child_process');
const root = path.resolve(__dirname, '..');
const read = (f) => fs.readFileSync(path.join(root, f), 'utf8');
const walk = (d) => fs.readdirSync(path.join(root, d), { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? walk(d + '/' + e.name) : [d + '/' + e.name]));
let failed = 0;
function test(name, fn) { try { fn(); console.log('✓ ' + name); } catch (e) { failed++; console.log('✗ ' + name + '\n  ' + e.message); } }

const version = JSON.parse(read('app/version.json')).version;

test('version.json، CHANGELOG، ROADMAP و manifest هم‌نسخه‌اند', () => {
  assert.strictEqual(read('CHANGELOG.md').match(/^## \[(\d+\.\d+\.\d+)\]/m)[1], version);
  assert.ok(new RegExp('^\\| \\*\\*' + version.replace(/\./g, '\\.') + '\\*\\*.*✅', 'm').test(read('ROADMAP.md')));
  assert.strictEqual(JSON.parse(read('app/release-manifest.json')).version, version);
});

test('هش فایل‌ها با release-manifest می‌خواند', () => {
  const files = JSON.parse(read('app/release-manifest.json')).files;
  const bad = Object.keys(files).filter((f) => !fs.existsSync(path.join(root, f)) || crypto.createHash('sha256').update(fs.readFileSync(path.join(root, f))).digest('hex') !== files[f]);
  assert.deepStrictEqual(bad, []);
});

test('سینتکس JavaScript', () => {
  walk('app/views/assets/js').concat('app/views/assets/sw.js').forEach((f) => execFileSync(process.execPath, ['--check', path.join(root, f)]));
});

test('گزینه‌های fetch در فایل‌های JS ثابت (literal) هستند', () => {
  const bad = walk('app/views/assets/js').filter((f) => !/jquery|\.min\./.test(f) && /\bfetch\(\s*[^,()]+,\s*[A-Za-z_$][\w$]*\s*\)/.test(read(f)));
  assert.deepStrictEqual(bad, []);
});

test('هر آیکون استفاده‌شده در اسپرایت وجود دارد', () => {
  const have = new Set([...read('app/views/layouts/icons.php').matchAll(/id="i-([a-z-]+)"/g)].map((m) => m[1]));
  const missing = [];
  walk('app').filter((f) => /\.(php|js)$/.test(f) && !/jquery|\.min\./.test(f)).forEach((f) => {
    for (const m of read(f).matchAll(/(?:\bicon|\bic)\('([a-z-]+)'\)|href="#i-([a-z-]+)"/g)) { const n = m[1] || m[2]; if (!have.has(n)) missing.push(f + ': ' + n); }
  });
  assert.deepStrictEqual(missing, []);
});

test('manifest اپ: شروع از ریشهٔ سایت و آیکون‌ها با اندازهٔ درست', () => {
  const m = JSON.parse(read('app/views/assets/manifest.webmanifest'));
  const at = 'https://example.test/sub/app/views/assets/manifest.webmanifest';
  assert.strictEqual(new URL(m.start_url, at).href, 'https://example.test/sub/');
  assert.strictEqual(new URL(m.scope, at).href, 'https://example.test/sub/');
  m.icons.forEach((i) => {
    const png = fs.readFileSync(path.join(root, 'app/views/assets', i.src));
    assert.strictEqual(png.readUInt32BE(16) + 'x' + png.readUInt32BE(20), i.sizes);
  });
});

test('service worker فقط ناوبری و فایل‌های ایستای نسخه‌دار را می‌گیرد', () => {
  const on = {};
  const self = { registration: { scope: 'https://example.test/' }, location: { origin: 'https://example.test' }, addEventListener: (n, f) => { on[n] = f; }, skipWaiting() {}, clients: {} };
  const never = () => new Promise(() => {});
  vm.runInNewContext(read('app/views/assets/sw.js'), { self, URL, Response: class {}, fetch: never, caches: { match: never, open: never, keys: never }, Promise });
  const handled = (url, mode, method) => { let hit = false; on.fetch({ request: { url: 'https://example.test' + url, mode: mode || 'cors', method: method || 'GET' }, respondWith() { hit = true; }, waitUntil() {} }); return hit; };
  assert.ok(handled('/app/views/assets/js/ui.js?v=1'));
  assert.ok(handled('/app/views/assets/fonts/x.woff2'));
  assert.ok(handled('/dashboard', 'navigate'));
  assert.ok(!handled('/messages/thread?with=2'));
  assert.ok(!handled('/notifications/poll'));
  assert.ok(!handled('/app/views/assets/images/logo-light.png'));
  assert.ok(!handled('/enroll', 'cors', 'POST'));
});

test('sw.js در ریشه نیست و از ریشه سرو می‌شود', () => {
  assert.ok(!fs.existsSync(path.join(root, 'sw.js')));
  const ht = read('.htaccess');
  const rule = ht.indexOf('RewriteRule ^sw\\.js$ app/views/assets/sw.js [L]');
  assert.ok(rule >= 0 && rule < ht.indexOf('index.php [QSA,L]'), 'rewrite باید پیش از front controller باشد');
  JSON.parse(read('app/obsolete.json')).remove.forEach((f) => assert.ok(!fs.existsSync(path.join(root, f)), 'فایل منسوخ هنوز هست: ' + f));
});

process.exit(failed ? 1 : 0);
