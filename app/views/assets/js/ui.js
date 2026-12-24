/* کلاسیار UI — تم و شخصی‌سازی زنده، توست، تأیید، لودر، پالت فرمان (Ctrl+K)، منو. بدون وابستگی به jQuery. */
(function () {
  'use strict';
  var CY = window.CY = window.CY || {};
  var root = document.documentElement;
  var $q = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function ic(n) { return '<svg class="cy-i"><use href="#i-' + n + '"/></svg>'; }

  /* ---------- پالت رنگ از یک رنگ اصلی (باید با Theme::paletteCss در PHP یکی باشد) ---------- */
  var SH = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];
  var LT = { 50: .965, 100: .93, 200: .86, 300: .76, 400: .65, 500: .55, 600: .47, 700: .39, 800: .32, 900: .26, 950: .16 };
  var SF = { 50: .75, 100: .75, 200: .8, 300: .88, 400: 1, 500: 1, 600: 1, 700: 1, 800: .95, 900: .9, 950: .85 };
  function hexToHsl(hex) {
    hex = String(hex).replace('#', '');
    var r = parseInt(hex.substr(0, 2), 16) / 255, g = parseInt(hex.substr(2, 2), 16) / 255, b = parseInt(hex.substr(4, 2), 16) / 255;
    var mx = Math.max(r, g, b), mn = Math.min(r, g, b), l = (mx + mn) / 2, h = 0, s = 0, d = mx - mn;
    if (d !== 0) {
      s = l > .5 ? d / (2 - mx - mn) : d / (mx + mn);
      if (mx === r) h = (g - b) / d + (g < b ? 6 : 0); else if (mx === g) h = (b - r) / d + 2; else h = (r - g) / d + 4;
      h *= 60;
    }
    return [h, s, l];
  }
  function hslToRgb(h, s, l) {
    h = (((h % 360) + 360) % 360) / 360;
    var q = l < .5 ? l * (1 + s) : l + s - l * s, p = 2 * l - q;
    function f(t) { if (t < 0) t += 1; if (t > 1) t -= 1; if (t < 1 / 6) return p + (q - p) * 6 * t; if (t < 1 / 2) return q; if (t < 2 / 3) return p + (q - p) * (2 / 3 - t) * 6; return p; }
    return [Math.round(f(h + 1 / 3) * 255), Math.round(f(h) * 255), Math.round(f(h - 1 / 3) * 255)];
  }
  function lum(c) { var a = c.map(function (v) { v /= 255; return v <= .03928 ? v / 12.92 : Math.pow((v + .055) / 1.055, 2.4); }); return .2126 * a[0] + .7152 * a[1] + .0722 * a[2]; }
  function whiteContrast(c) { return 1.05 / (lum(c) + .05); }
  function paletteCss(hex) {
    var o = hexToHsl(hex), h = o[0], s = o[1], d = 0, i;
    for (i = 0; i < 30; i++) { if (whiteContrast(hslToRgb(h, Math.min(1, s * SF[600]), LT[600] - d)) >= 4.5) break; d += .01; }
    var L = ':root{', D = '[data-theme="dark"]{';
    SH.forEach(function (k) {
      var l = LT[k]; if (k >= 400) l = Math.max(.08, l - d);
      var v = hslToRgb(h, Math.min(1, s * SF[k]), l).join(' ');
      L += '--p-' + k + ':' + v + ';--p-t' + k + ':' + v + ';';
    });
    var as = Math.min(1, Math.max(.55, s * .9));
    L += '--a-400:' + hslToRgb(h + 40, as, .6).join(' ') + ';--a-500:' + hslToRgb(h + 40, as, .5).join(' ') + ';}';
    [[50, .12], [100, .16], [200, .22], [300, .32]].forEach(function (p) { D += '--p-' + p[0] + ':' + hslToRgb(h, Math.min(1, s * .55), p[1]).join(' ') + ';'; });
    [[500, .66], [600, .72], [700, .8], [800, .87], [900, .93]].forEach(function (p) { D += '--p-t' + p[0] + ':' + hslToRgb(h, Math.min(1, s * .85), p[1]).join(' ') + ';'; });
    return L + D + '}';
  }
  CY.paletteCss = paletteCss;

  /* ---------- اعمال ترجیحات ظاهری ---------- */
  function sysDark() { return !!(window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches); }
  function resolveMode(m) { return m === 'auto' ? (sysDark() ? 'dark' : 'light') : m; }
  function applyPrefs(p) {
    if (!p) return;
    if (p.mode) { root.setAttribute('data-theme-mode', p.mode); root.setAttribute('data-theme', resolveMode(p.mode)); syncToggles(); }
    ['layout', 'radius', 'density', 'font', 'bg', 'glass', 'motion', 'scale', 'skin'].forEach(function (k) { if (p[k] != null && p[k] !== '') root.setAttribute('data-' + k, p[k]); });
    if (p.accent && /^#[0-9a-f]{6}$/i.test(p.accent)) {
      var st = $q('#cy-accent'); if (!st) { st = document.createElement('style'); st.id = 'cy-accent'; document.head.appendChild(st); }
      st.textContent = paletteCss(p.accent);
    }
  }
  CY.applyPrefs = applyPrefs;
  var saveTimer;
  function savePrefs(p) {
    CY.prefs = CY.prefs || {}; Object.keys(p).forEach(function (k) { CY.prefs[k] = p[k]; });
    if (p.mode) { try { document.cookie = 'cy_mode=' + p.mode + ';path=/;max-age=31536000;samesite=lax'; localStorage.setItem('cy_mode', p.mode); } catch (e) {} }
    if (!CY.user || !CY.user.id || !CY.csrf) return;
    clearTimeout(saveTimer);
    saveTimer = setTimeout(function () {
      var b = new URLSearchParams(); b.append(CY.csrf.field, CY.csrf.token);
      Object.keys(p).forEach(function (k) { b.append('prefs[' + k + ']', p[k]); });
      fetch(CY.base + '/appearance/save', { method: 'POST', body: b, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); }).then(function (j) { if (j && j.ok === false && j.msg) toast(j.msg, 'warn'); }).catch(function () {});
    }, 350);
  }

  /* ---------- حالت روشن/تیره ---------- */
  var MODES = ['auto', 'light', 'dark'], MODE_LABEL = { auto: 'خودکار', light: 'روشن', dark: 'تیره' }, MODE_ICON = { auto: 'monitor', light: 'sun', dark: 'moon' };
  function curMode() { return root.getAttribute('data-theme-mode') || 'auto'; }
  function syncToggles() {
    var m = curMode();
    $$('.theme-toggle').forEach(function (b) {
      b.setAttribute('aria-label', 'حالت نمایش: ' + MODE_LABEL[m]);
      b.innerHTML = ic(MODE_ICON[m]) + '<span class="cy-lbl">' + MODE_LABEL[m] + '</span>';
    });
  }
  function cycleMode() { var n = MODES[(MODES.indexOf(curMode()) + 1) % 3]; applyPrefs({ mode: n }); savePrefs({ mode: n }); }
  if (window.matchMedia) { var mq = matchMedia('(prefers-color-scheme: dark)'); (mq.addEventListener ? mq.addEventListener.bind(mq, 'change') : mq.addListener.bind(mq))(function () { if (curMode() === 'auto') applyPrefs({ mode: 'auto' }); }); }

  /* ---------- توست ---------- */
  function toastBox() { var t = $q('#cyToasts'); if (!t) { t = document.createElement('div'); t.id = 'cyToasts'; t.className = 'cy-toasts'; t.setAttribute('aria-live', 'polite'); document.body.appendChild(t); } return t; }
  function toast(msg, type) {
    type = ['success', 'error', 'warn', 'info'].indexOf(type) >= 0 ? type : 'info';
    var el = document.createElement('div'); el.className = 'cy-toast ' + type; el.setAttribute('role', type === 'error' ? 'alert' : 'status');
    el.innerHTML = ic({ success: 'check', error: 'alert', warn: 'alert', info: 'info' }[type]) + '<span>' + esc(msg) + '</span>';
    toastBox().appendChild(el);
    var kill = function () { el.classList.add('is-out'); setTimeout(function () { el.remove(); }, 320); };
    setTimeout(kill, type === 'error' ? 6500 : 4200); el.addEventListener('click', kill);
  }
  window.ClassyarUI = { escapeHtml: esc, toast: toast };

  /* ---------- پنجرهٔ تأیید ---------- */
  window.classyarConfirm = function (message, o) {
    o = o || {};
    return new Promise(function (resolve) {
      var m = document.createElement('div'); m.className = 'cy-modal'; m.setAttribute('role', 'dialog'); m.setAttribute('aria-modal', 'true');
      m.innerHTML = '<div class="cy-modal-box sm"><h3 style="margin:0 0 .5rem;font-weight:800;font-size:1.05rem">' + esc(o.title || 'تأیید عملیات') + '</h3><p style="margin:0 0 1.2rem;color:rgb(var(--n-t600))">' + esc(message || 'آیا مطمئن هستید؟') + '</p><div style="display:flex;gap:.5rem;justify-content:flex-end"><button type="button" class="cy-btn cy-btn-ghost" data-no>' + esc(o.cancelText || 'انصراف') + '</button><button type="button" class="cy-btn cy-grad-danger" data-yes>' + esc(o.okText || 'تأیید') + '</button></div></div>';
      document.body.appendChild(m);
      function done(v) { document.removeEventListener('keydown', key); m.remove(); resolve(v); }
      function key(e) { if (e.key === 'Escape') done(false); }
      m.addEventListener('mousedown', function (e) { if (e.target === m) done(false); });
      m.querySelector('[data-no]').onclick = function () { done(false); }; m.querySelector('[data-yes]').onclick = function () { done(true); };
      document.addEventListener('keydown', key); m.querySelector('[data-yes]').focus();
    });
  };
  document.addEventListener('submit', function (ev) {
    var f = ev.target; if (!f || !f.matches || !f.matches('form[data-confirm]')) return;
    if (f.dataset.confirmed === '1') { f.dataset.confirmed = ''; return; }
    ev.preventDefault();
    window.classyarConfirm(f.getAttribute('data-confirm')).then(function (ok) { if (!ok) return; f.dataset.confirmed = '1'; if (f.requestSubmit) f.requestSubmit(); else f.submit(); });
  }, true);

  /* ---------- پیش‌نمایش فایل تصویر قبل از آپلود: <input type="file" data-preview="شناسهٔ img"> (لوگو و آیکن سایت) ---------- */
  document.addEventListener('change', function (ev) {
    var inp = ev.target; if (!inp || !inp.matches || !inp.matches('input[type=file][data-preview]')) return;
    var img = document.getElementById(inp.getAttribute('data-preview')); if (!img) return;
    if (img._cyUrl) { URL.revokeObjectURL(img._cyUrl); img._cyUrl = null; }
    var f = inp.files && inp.files[0];
    if (!f || (!/^image\//.test(f.type) && !/\.ico$/i.test(f.name))) { img.hidden = true; img.removeAttribute('src'); return; }
    img._cyUrl = URL.createObjectURL(f); img.src = img._cyUrl; img.hidden = false;
  });

  /* ---------- لودر: نوار پیشرفت (راست به چپ) + چرخانک اگر طول بکشد ---------- */
  var bar, barI, ovl, ovlTimer, barTimer;
  function loaderEls() { bar = bar || $q('#cyProgress'); barI = barI || (bar && bar.firstElementChild); ovl = ovl || $q('#cyLoader'); }
  function loaderShow() {
    loaderEls(); if (!bar) return; clearTimeout(barTimer);
    bar.classList.add('is-on'); barI.style.transition = 'none'; barI.style.width = '0'; void barI.offsetWidth; barI.style.transition = 'width .5s ease'; barI.style.width = '35%';
    barTimer = setTimeout(function () { barI.style.transition = 'width 8s cubic-bezier(.1,.7,.2,1)'; barI.style.width = '88%'; }, 350);
    clearTimeout(ovlTimer); ovlTimer = setTimeout(function () { if (ovl) ovl.hidden = false; }, 900);
  }
  function loaderHide() {
    loaderEls(); if (!bar) return; clearTimeout(ovlTimer); clearTimeout(barTimer); if (ovl) ovl.hidden = true;
    barI.style.transition = 'width .25s ease'; barI.style.width = '100%'; setTimeout(function () { bar.classList.remove('is-on'); }, 260);
  }
  window.ClassyarLoader = { show: loaderShow, hide: loaderHide };
  window.addEventListener('pageshow', loaderHide);
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest && ev.target.closest('a[href]:not([data-no-loader])');
    if (!a || ev.defaultPrevented || ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
    if ((a.getAttribute('target') || '').toLowerCase() === '_blank' || a.hasAttribute('download')) return;
    var href = (a.getAttribute('href') || '').trim(); if (!href || href[0] === '#' || /^(javascript|mailto|tel):/i.test(href)) return;
    var u; try { u = new URL(href, location.href); } catch (e) { return; }
    if (u.origin !== location.origin || /\/export|\/csv|\/print/.test(u.pathname)) return;
    if (u.pathname === location.pathname && u.search === location.search && u.hash) return;
    loaderShow();
  });
  document.addEventListener('submit', function (ev) {
    var f = ev.target; if (ev.defaultPrevented || !f.matches || f.matches('[data-no-loader],[data-export],[download],[data-confirm]') || (f.getAttribute('target') || '') === '_blank') return;
    loaderShow();
  });

  /* ---------- منو: کشو (موبایل)، جمع‌شدن، کشوییِ کاربر ---------- */
  function drawer(on) { root.classList.toggle('cy-drawer', on); }
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (t.closest('#cyBurger') || t.closest('[data-drawer]')) { drawer(!root.classList.contains('cy-drawer')); return; }
    if (t.closest('.cy-scrim') || (t.closest('.cy-nav-item') && root.classList.contains('cy-drawer'))) drawer(false);
    if (t.closest('[data-collapse]')) { var c = root.getAttribute('data-sidebar') === 'collapsed' ? '' : 'collapsed'; if (c) root.setAttribute('data-sidebar', c); else root.removeAttribute('data-sidebar'); try { localStorage.setItem('cy_sidebar', c); } catch (x) {} return; }
    var dd = t.closest('.cy-dd'); $$('.cy-dd.is-open').forEach(function (o) { if (o !== dd) o.classList.remove('is-open'); });
    if (dd && t.closest('[data-dd]')) dd.classList.toggle('is-open');
    if (t.closest('.theme-toggle')) cycleMode();
    var cp = t.closest('[data-copy]'); if (cp && navigator.clipboard) navigator.clipboard.writeText(cp.getAttribute('data-copy')).then(function () { toast('کپی شد.', 'success'); });
    if (t.closest('[data-open-palette]')) openPalette();
  });
  var topbar = $q('.cy-topbar'); if (topbar) { var sc = function () { topbar.classList.toggle('is-scrolled', window.scrollY > 6); }; window.addEventListener('scroll', sc, { passive: true }); sc(); }

  /* ---------- پالت فرمان ---------- */
  function norm(s) { return String(s || '').toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[\u064B-\u065F\u200c]/g, '').replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }); }
  var pal, palIn, palList, palItems = [], palSel = 0, palCmds = [];
  var palRemote = { q: '', items: [], busy: false }, palTimer;
  /* جستجوی سرور (کاربران، ترم‌ها، تنظیمات)؛ دسترسی سمت سرور بررسی می‌شود. */
  function palSearch() {
    clearTimeout(palTimer);
    var q = palIn.value.trim();
    palRemote = { q: q, items: [], busy: q.length >= 2 && !!(CY.user && CY.user.id) };
    if (!palRemote.busy) return;
    var mine = palRemote;
    palTimer = setTimeout(function () {
      fetch(CY.base + '/search?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); }).then(function (j) { mine.items = (j && j.items) || []; })
        .catch(function () {})
        .then(function () { if (mine !== palRemote) return; mine.busy = false; var keep = palSel; palRender(); if (keep < palItems.length) palMove(keep); });
    }, 250);
  }
  function palCommands() {
    var c = (CY.nav || []).map(function (n) { return { t: n.t, g: n.g || 'صفحه‌ها', i: n.i || 'home', u: n.u, k: n.k || '' }; });
    c.push({ t: 'تغییر حالت روشن / تیره', g: 'اقدام‌ها', i: 'moon', run: cycleMode, k: 'تم تاریک روشن dark light' });
    c.push({ t: 'ظاهر و شخصی‌سازی من', g: 'اقدام‌ها', i: 'palette', u: CY.base + '/appearance', k: 'تم رنگ فونت ظاهر' });
    c.push({ t: 'جمع / باز کردن منوی کناری', g: 'اقدام‌ها', i: 'sidebar', run: function () { var b = $q('[data-collapse]'); if (b) b.click(); }, k: 'سایدبار منو' });
    if (CY.user && CY.user.id) {
      c.push({ t: 'پیام‌ها', g: 'صفحه‌ها', i: 'chat', u: CY.base + '/messages', k: 'گفتگو صندوق message' });
      c.push({ t: 'اعلان‌ها', g: 'صفحه‌ها', i: 'bell', u: CY.base + '/notifications', k: 'خبر notification' });
      if (CY.startTour) c.push({ t: 'مشاهدهٔ دوبارهٔ راهنما', g: 'اقدام‌ها', i: 'help', run: CY.startTour, k: 'تور آموزش' });
    }
    c.push({ t: 'میان‌برهای صفحه‌کلید', g: 'اقدام‌ها', i: 'help', run: helpModal, k: 'shortcut راهنما' });
    return c;
  }
  function score(c, q) { var t = norm(c.t), k = norm(c.k), g = norm(c.g), ws = q.split(/\s+/).filter(Boolean), s = 0; for (var i = 0; i < ws.length; i++) { var p = t.indexOf(ws[i]); if (p === 0) s += 4; else if (p > 0) s += 3; else if (k.indexOf(ws[i]) >= 0) s += 2; else if (g.indexOf(ws[i]) >= 0) s += 1; else return 0; } return s; }
  function palRender() {
    var q = norm(palIn.value.trim()); palItems = palCmds.map(function (c) { return { c: c, s: q ? score(c, q) : 1 }; }).filter(function (x) { return x.s > 0; }).sort(function (a, b) { return b.s - a.s; }).map(function (x) { return x.c; }).slice(0, 40).concat(palRemote.items);
    palSel = 0; var html = '', last = '';
    palItems.forEach(function (c, i) { if (c.g !== last) { html += '<div class="cy-pal-group">' + esc(c.g) + '</div>'; last = c.g; } html += '<a href="#" class="cy-pal-item' + (i === 0 ? ' is-sel' : '') + '" data-i="' + i + '">' + ic(c.i) + '<span>' + esc(c.t) + '</span></a>'; });
    palList.innerHTML = html || '<div class="cy-pal-empty">' + (palRemote.busy ? 'در حال جستجو…' : 'چیزی پیدا نشد.') + '</div>';
  }
  function palGo(i) { var c = palItems[i]; if (!c) return; closePalette(); if (c.run) c.run(); else if (c.u) { loaderShow(); location.href = c.u; } }
  function palMove(d) { var els = $$('.cy-pal-item', palList); if (!els.length) return; els[palSel].classList.remove('is-sel'); palSel = (palSel + d + els.length) % els.length; els[palSel].classList.add('is-sel'); els[palSel].scrollIntoView({ block: 'nearest' }); }
  function openPalette() {
    if (!pal) {
      pal = document.createElement('div'); pal.className = 'cy-modal'; pal.hidden = true; pal.setAttribute('role', 'dialog'); pal.setAttribute('aria-modal', 'true');
      pal.innerHTML = '<div class="cy-modal-box"><div class="cy-pal-in">' + ic('search') + '<input type="text" autocomplete="off" spellcheck="false" placeholder="کجا بروم؟ چه کاری انجام بدهم؟" aria-label="جستجو"><span class="cy-kbd">Esc</span></div><div class="cy-pal-list"></div><div class="cy-pal-foot"><span>↑↓ انتخاب</span><span>Enter باز کردن</span><span>? میان‌برها</span></div></div>';
      document.body.appendChild(pal); palIn = $q('input', pal); palList = $q('.cy-pal-list', pal);
      pal.addEventListener('mousedown', function (e) { if (e.target === pal) closePalette(); });
      palIn.addEventListener('input', function () { palSearch(); palRender(); });
      palList.addEventListener('click', function (e) { var a = e.target.closest('.cy-pal-item'); if (a) { e.preventDefault(); palGo(+a.getAttribute('data-i')); } });
      palIn.addEventListener('keydown', function (e) { if (e.key === 'ArrowDown') { e.preventDefault(); palMove(1); } else if (e.key === 'ArrowUp') { e.preventDefault(); palMove(-1); } else if (e.key === 'Enter') { e.preventDefault(); palGo(palSel); } });
    }
    palCmds = palCommands(); pal.hidden = false; palIn.value = ''; palSearch(); palRender(); palIn.focus();
  }
  function closePalette() { if (pal) pal.hidden = true; }
  function helpModal() {
    var m = document.createElement('div'); m.className = 'cy-modal';
    m.innerHTML = '<div class="cy-modal-box sm"><h3 style="margin:0 0 .8rem;font-weight:800">میان‌برهای صفحه‌کلید</h3><div style="display:grid;gap:.5rem;font-size:.88rem"><div><span class="cy-kbd">Ctrl</span> + <span class="cy-kbd">K</span> یا <span class="cy-kbd">/</span> — جستجو و پالت فرمان</div><div><span class="cy-kbd">T</span> — تغییر حالت روشن/تیره</div><div><span class="cy-kbd">B</span> — جمع‌کردن منوی کناری</div><div><span class="cy-kbd">?</span> — همین راهنما</div><div><span class="cy-kbd">Esc</span> — بستن</div></div></div>';
    document.body.appendChild(m); var k = function (e) { if (e.key === 'Escape') { m.remove(); document.removeEventListener('keydown', k); } };
    m.addEventListener('mousedown', function (e) { if (e.target === m) { m.remove(); document.removeEventListener('keydown', k); } }); document.addEventListener('keydown', k);
  }
  function typing(e) { var t = e.target; return t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable); }
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && (e.code === 'KeyK' || e.key === 'k' || e.key === 'K')) { e.preventDefault(); openPalette(); return; }
    if (e.key === 'Escape') { closePalette(); drawer(false); }
    if (typing(e) || e.ctrlKey || e.metaKey || e.altKey) return;
    if (e.key === '/') { e.preventDefault(); openPalette(); }
    else if (e.key === '?' || e.key === '؟') helpModal();
    else if (e.key === 't' || e.key === 'T') cycleMode();
    else if (e.key === 'b' || e.key === 'B') { var b = $q('[data-collapse]'); if (b) b.click(); }
  });

  /* ---------- صفحهٔ ظاهر: پیش‌نمایش زنده ---------- */
  function initAppearance() {
    var form = $q('[data-appearance]'); if (!form) return;
    function ctl(k) { return $$('[data-pref="' + k + '"]', form); }
    function setCtl(k, v) { ctl(k).forEach(function (el) { if (el.type === 'radio') el.checked = (el.value === String(v)); else el.value = v; }); $$('[data-swatch]', form).forEach(function (s) { s.classList.toggle('is-on', k === 'accent' && s.getAttribute('data-swatch').toLowerCase() === String(v).toLowerCase()); }); }
    function change(k, v) { var o = {}; o[k] = k === 'scale' ? String(v) : v; applyPrefs(o); }
    $$('[data-pref]', form).forEach(function (el) {
      var k = el.getAttribute('data-pref');
      el.addEventListener(el.type === 'radio' || el.tagName === 'SELECT' || el.type === 'color' ? 'change' : 'input', function () {
        if (el.type === 'radio' && !el.checked) return;
        change(k, el.value); if (k === 'accent') { setCtl('accent', el.value); }
      });
    });
    $$('[data-swatch]', form).forEach(function (s) { s.addEventListener('click', function () { var v = s.getAttribute('data-swatch'); setCtl('accent', v); change('accent', v); }); });
    $$('[data-preset]', form).forEach(function (b) {
      b.addEventListener('click', function (e) { e.preventDefault(); var p = {}; try { p = JSON.parse(b.getAttribute('data-preset')); } catch (x) {} Object.keys(p).forEach(function (k) { setCtl(k, p[k]); change(k, p[k]); }); toast('قالب «' + (b.getAttribute('data-name') || '') + '» اعمال شد؛ برای ماندگاری ذخیره کنید.', 'info'); });
    });
  }

  /* ---------- فیلتر جمع‌شونده (فقط موبایل؛ دکمه [data-cy-collapse] + عنصر بعدی .cy-collapsible) ---------- */
  function cyActiveCount(box) {
    var n = 0;
    $$('input,select,textarea', box).forEach(function (el) {
      if (el.closest('.cy-keep') || el.type === 'hidden' || el.type === 'button' || el.type === 'submit') return;
      if (el.tagName === 'SELECT') {
        var f = el.options.length ? el.options[0].value : '';
        if ((f === '' || f === 'all') && el.value !== f) n++;
      } else if (el.type === 'checkbox') { if (el.checked) n++; }
      else if (el.type === 'radio') { return; }
      else if (String(el.value || '').trim() !== '') n++;
    });
    return n;
  }
  function cyFilterBadge(box) {
    var btn = box.previousElementSibling;
    if (!btn || !btn.hasAttribute('data-cy-collapse')) return;
    var b = btn.querySelector('.cy-ft-badge'), n = cyActiveCount(box);
    if (!b) return;
    b.hidden = n === 0;
    b.textContent = n ? n.toLocaleString('fa-IR') : '';
    btn.classList.toggle('has-active', n > 0);
  }
  function initCollapsibles() {
    $$('[data-cy-collapse]').forEach(function (btn, i) {
      var box = btn.nextElementSibling;
      if (!box || !box.classList.contains('cy-collapsible')) return;
      if (!box.id) box.id = 'cyFilters' + i;
      btn.setAttribute('aria-controls', box.id);
      cyFilterBadge(box);
    });
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('[data-cy-collapse]');
    if (!btn) return;
    var box = btn.nextElementSibling;
    if (!box || !box.classList.contains('cy-collapsible')) return;
    var open = box.classList.toggle('is-open');
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  function onFilterChange(e) {
    var box = e.target.closest && e.target.closest('.cy-collapsible');
    if (box) cyFilterBadge(box);
  }
  document.addEventListener('input', onFilterChange);
  document.addEventListener('change', onFilterChange);

  /* ---------- راه‌اندازی ---------- */
  function boot() {
    syncToggles();
    initCollapsibles();
    if (CY.flash) CY.flash.forEach(function (f) { toast(f.message, f.type); });
    try { var c = localStorage.getItem('cy_sidebar'); if (c === 'collapsed' && !root.getAttribute('data-sidebar')) root.setAttribute('data-sidebar', 'collapsed'); } catch (e) {}
    initAppearance(); loaderHide();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
