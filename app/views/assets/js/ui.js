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

  /* ---------- کامپوننت مشترک دیالوگ: Esc، تلهٔ فوکوس، برگرداندن فوکوس، قفل اسکرول ---------- */
  var dlgStack = [];
  var FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]):not([type=hidden]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';
  function shown(el) { return !!el && el.getClientRects().length > 0; }
  function touch() { return !!(window.matchMedia && window.matchMedia('(pointer:coarse)').matches); }
  function pickerOpen() { var p = document.querySelector('jdp-container'); if (!p) return false; var c = window.getComputedStyle(p); return c.display !== 'none' && c.visibility !== 'hidden'; }
  function pickerHide() { if (window.jalaliDatepicker && window.jalaliDatepicker.hide) window.jalaliDatepicker.hide(); }
  function dlgFind(el) { for (var i = dlgStack.length - 1; i >= 0; i--) if (dlgStack[i].el === el) return i; return -1; }
  function dlgOpen(el, o) {
    if (dlgFind(el) >= 0) return;
    var d = { el: el, close: o.close, prev: document.activeElement, dirty: false };
    dlgStack.push(d);
    document.documentElement.classList.add('cy-lock');
    setTimeout(function () {
      if (dlgFind(el) < 0 || (el.contains(document.activeElement) && document.activeElement !== el)) return;
      var t = o.focus || el.querySelector('[autofocus]');
      /* روی لمسی فیلد را فوکوس نمی‌کنیم تا صفحه‌کلید ناخواسته باز نشود؛ فیلد تاریخ هم تقویم را خودکار باز می‌کند */
      if (!t && !touch()) t = $$('input:not([type=hidden]):not([type=checkbox]):not([data-jdp]),select,textarea', el).filter(function (x) { return shown(x) && !x.disabled && !x.readOnly; })[0];
      if (!t) t = $$('[id^="cancel"],[data-no]', el).filter(shown)[0] || $$('[id^="close"]', el).filter(shown)[0];
      if (!t) { t = el.firstElementChild || el; t.setAttribute('tabindex', '-1'); }
      t.focus({ preventScroll: true });
    }, o.focus ? 0 : 60);
  }
  function dlgClosed(el) {
    var i = dlgFind(el); if (i < 0) return;
    var d = dlgStack.splice(i, 1)[0];
    if (!dlgStack.length) document.documentElement.classList.remove('cy-lock');
    pickerHide();
    if (d.prev && d.prev !== document.body && document.contains(d.prev) && d.prev.focus) d.prev.focus({ preventScroll: true });
  }
  window.addEventListener('keydown', function (e) {
    var d = dlgStack[dlgStack.length - 1];
    if (e.key === 'Escape' && pickerOpen()) { e.preventDefault(); e.stopPropagation(); pickerHide(); return; }
    if (!d) return;
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); d.close(); return; }
    if (e.key !== 'Tab') return;
    var f = $$(FOCUSABLE, d.el).filter(shown); if (!f.length) { e.preventDefault(); return; }
    var first = f[0], last = f[f.length - 1], a = document.activeElement;
    if (!d.el.contains(a)) { e.preventDefault(); first.focus(); }
    else if (e.shiftKey && a === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && a === last) { e.preventDefault(); first.focus(); }
  }, true);

  /* مودال‌های صفحه‌ها (div.fixed.inset-0 با id منتهی به Modal): باز/بسته‌شدن را خود صفحه انجام می‌دهد */
  function initPageDialogs() {
    $$('[data-jdp]').forEach(function (inp) { inp.setAttribute('autocomplete', 'off'); if (touch()) inp.setAttribute('inputmode', 'none'); });
    $$('div.fixed.inset-0[id$="Modal"]').forEach(function (el, n) {
      var x = el.querySelector('[id^="close"]'), h = el.querySelector('h2,h3');
      el.setAttribute('role', 'dialog'); el.setAttribute('aria-modal', 'true');
      if (h) { if (!h.id) h.id = 'cyDlgTitle' + n; el.setAttribute('aria-labelledby', h.id); }
      if (x) { x.type = 'button'; x.setAttribute('aria-label', 'بستن'); }
      var close = function () { if (x) x.click(); };
      var sync = function () {
        if (window.getComputedStyle(el).display === 'none') dlgClosed(el);
        else dlgOpen(el, { close: close });
      };
      new MutationObserver(sync).observe(el, { attributes: true, attributeFilter: ['style', 'class'] });
      var dirty = function () { var i = dlgFind(el); if (i >= 0) dlgStack[i].dirty = true; };
      el.addEventListener('input', dirty); el.addEventListener('change', dirty);
      /* کلیک روی پس‌زمینه می‌بندد؛ مگر فرم دست‌خورده باشد یا تقویم باز بوده باشد */
      var armed = false;
      function outside(t) { return t === el || (t.parentNode === el); }
      el.addEventListener('mousedown', function (e) { armed = outside(e.target) && !pickerOpen(); });
      el.addEventListener('click', function (e) {
        var i = dlgFind(el);
        if (armed && outside(e.target) && i >= 0 && !dlgStack[i].dirty) close();
        armed = false;
      });
      sync();
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initPageDialogs); else initPageDialogs();

  /* ---------- درگ‌ودراپ سبک با Pointer Events (ماوس و لمس) ---------- */
  window.cyDrag = function (o) {
    var st = null, swallow = false;
    function stop(drop) {
      if (!st) return;
      var s = st; st = null;
      document.removeEventListener('pointermove', move); document.removeEventListener('pointerup', up);
      document.removeEventListener('pointercancel', cancel); document.removeEventListener('keydown', key, true);
      if (!s.ghost) return;
      cancelAnimationFrame(s.raf); s.ghost.remove(); s.item.classList.remove('cy-drag-source');
      document.documentElement.classList.remove('cy-dragging');
      $$(o.targets).forEach(function (t) { t.classList.remove('cy-drop-ok', 'cy-drop-over'); });
      swallow = true; setTimeout(function () { swallow = false; }, 0);
      if (drop && s.over) o.onDrop(s.over, s.item);
    }
    function hit() {
      var el = document.elementFromPoint(st.x, st.y), t = el && el.closest(o.targets);
      if (t && !t.classList.contains('cy-drop-ok')) t = null;
      if (t === st.over) return;
      if (st.over) st.over.classList.remove('cy-drop-over');
      st.over = t; if (t) t.classList.add('cy-drop-over');
    }
    function tick() {
      var dy = st.y < 90 ? -12 : (st.y > window.innerHeight - 70 ? 12 : 0);
      if (dy) { window.scrollBy(0, dy); hit(); }
      st.raf = requestAnimationFrame(tick);
    }
    function move(e) {
      st.x = e.clientX; st.y = e.clientY;
      if (!st.ghost) {
        if (Math.abs(st.x - st.x0) + Math.abs(st.y - st.y0) < 6) return;
        st.ghost = document.createElement('div'); st.ghost.className = 'cy-drag-ghost'; st.ghost.textContent = o.label(st.item);
        document.body.appendChild(st.ghost);
        st.item.classList.add('cy-drag-source'); document.documentElement.classList.add('cy-dragging');
        $$(o.targets).forEach(function (t) { if (!o.canDrop || o.canDrop(t, st.item)) t.classList.add('cy-drop-ok'); });
        st.raf = requestAnimationFrame(tick);
      }
      st.ghost.style.transform = 'translate(' + st.x + 'px,' + st.y + 'px) translate(-50%,-130%)';
      hit();
    }
    function up() { stop(true); }
    function cancel() { stop(false); }
    function key(e) { if (e.key === 'Escape') { e.preventDefault(); stop(false); } }
    document.addEventListener('pointerdown', function (e) {
      var h = e.target.closest && e.target.closest(o.handle); if (!h || e.button !== 0 || st) return;
      e.preventDefault();
      st = { item: h.closest(o.item), x0: e.clientX, y0: e.clientY, x: e.clientX, y: e.clientY, over: null, ghost: null };
      document.addEventListener('pointermove', move); document.addEventListener('pointerup', up);
      document.addEventListener('pointercancel', cancel); document.addEventListener('keydown', key, true);
    });
    /* کلیک/Enter روی دستگیره (بدون کشیدن) جایگزین صفحه‌کلیدی است */
    document.addEventListener('click', function (e) {
      var h = e.target.closest && e.target.closest(o.handle); if (!h || swallow) return;
      if (o.onClick) o.onClick(h.closest(o.item));
    });
  };

  /* ---------- ناحیهٔ رها کردن فایل برای همهٔ ورودی‌های فایل (ارسال با همان فرم و CSRF) ---------- */
  function accepts(file, accept) {
    if (!accept) return true;
    var name = file.name.toLowerCase(), type = (file.type || '').toLowerCase();
    return accept.toLowerCase().split(',').some(function (a) {
      a = a.trim();
      return a.charAt(0) === '.' ? name.slice(-a.length) === a : (a.slice(-2) === '/*' ? type.indexOf(a.slice(0, -1)) === 0 : type === a);
    });
  }
  function initDropzones() {
    $$('input[type=file]').forEach(function (inp) {
      if (!shown(inp) && inp.classList.contains('hidden')) return;
      var z = document.createElement('div'), info = document.createElement('span'), depth = 0;
      var hint = 'فایل را اینجا رها کنید یا کلیک کنید';
      z.className = 'cy-drop'; info.className = 'cy-drop-info'; info.setAttribute('aria-live', 'polite'); info.textContent = hint;
      inp.parentNode.insertBefore(z, inp); z.appendChild(info); z.appendChild(inp);
      function show(msg, bad) { info.textContent = msg; z.classList.toggle('is-bad', !!bad); z.classList.toggle('has-file', !bad && msg !== hint); }
      function sync() { var f = inp.files && inp.files[0]; show(f ? f.name + ' (' + Math.ceil(f.size / 1024).toLocaleString('fa-IR') + ' کیلوبایت)' : hint); }
      inp.addEventListener('change', sync);
      if (inp.form) inp.form.addEventListener('reset', function () { setTimeout(sync, 0); });
      z.addEventListener('click', function (e) { if (e.target !== inp && !inp.disabled) inp.click(); });
      z.addEventListener('dragenter', function (e) { e.preventDefault(); if (!inp.disabled) { depth++; z.classList.add('is-over'); } });
      z.addEventListener('dragover', function (e) { e.preventDefault(); e.dataTransfer.dropEffect = inp.disabled ? 'none' : 'copy'; });
      z.addEventListener('dragleave', function () { if (--depth <= 0) { depth = 0; z.classList.remove('is-over'); } });
      z.addEventListener('drop', function (e) {
        e.preventDefault(); depth = 0; z.classList.remove('is-over');
        var files = e.dataTransfer.files; if (inp.disabled || !files.length) return;
        if (files.length > 1 && !inp.multiple) return show('فقط یک فایل رها کنید.', true);
        if (!Array.prototype.every.call(files, function (f) { return accepts(f, inp.accept); })) return show('نوع فایل مجاز نیست (' + inp.accept.split(',').filter(function (a) { return a.charAt(0) === '.' || a.indexOf('image/') === 0; }).join('، ') + ')', true);
        inp.files = files;
        inp.dispatchEvent(new Event('change', { bubbles: true }));
      });
    });
    /* رها کردن بیرون از ناحیه، مرورگر را به فایل نبرد */
    if ($$('.cy-drop').length) ['dragover', 'drop'].forEach(function (ev) {
      window.addEventListener(ev, function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') >= 0) e.preventDefault(); });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initDropzones); else initDropzones();

  /* ---------- پنجرهٔ تأیید ---------- */
  window.classyarConfirm = function (message, o) {
    o = o || {};
    return new Promise(function (resolve) {
      var m = document.createElement('div'); m.className = 'cy-modal'; m.setAttribute('role', 'dialog'); m.setAttribute('aria-modal', 'true');
      var danger = o.tone ? o.tone === 'danger' : /حذف|پاک|برگرد/.test(message || '');
      m.setAttribute('aria-label', o.title || 'تأیید عملیات');
      m.innerHTML = '<div class="cy-modal-box sm"><h3 class="cy-dlg-title">' + esc(o.title || 'تأیید عملیات') + '</h3><p class="cy-dlg-text">' + esc(message || 'آیا مطمئن هستید؟') + '</p><div class="cy-dlg-actions"><button type="button" class="cy-btn cy-btn-ghost" data-no>' + esc(o.cancelText || 'انصراف') + '</button><button type="button" class="cy-btn ' + (danger ? 'cy-grad-danger' : 'cy-grad-success') + '" data-yes>' + esc(o.okText || 'تأیید') + '</button></div></div>';
      document.body.appendChild(m);
      function done(v) { m.remove(); dlgClosed(m); resolve(v); }
      m.addEventListener('mousedown', function (e) { if (e.target === m) done(false); });
      m.querySelector('[data-no]').onclick = function () { done(false); }; m.querySelector('[data-yes]').onclick = function () { done(true); };
      /* در عملیات حذف/برگشت، فوکوس روی «انصراف» تا Enter تصادفی کاری نکند */
      dlgOpen(m, { close: function () { done(false); }, focus: m.querySelector(danger ? '[data-no]' : '[data-yes]') });
    });
  };
  /* ---------- جلوگیری از دوباره‌کلیک: data-busy روی فرم و چرخانک روی دکمه ----------
     باید پیش از شنوندهٔ data-confirm ثبت شود تا فرمِ درحال‌ارسال دوباره پنجرهٔ تأیید باز نکند. */
  function busyStart(f, btn) {
    f.setAttribute('data-busy', '1');
    btn = btn || $$('button, input[type=submit]', f).filter(function (b) { return b.type === 'submit'; })[0];
    var locked = [];
    var t = setTimeout(function () {   // بعد از ساخت داده‌ی فرم؛ تا name/value دکمه حذف نشود
      $$('button, input[type=submit]', f).concat(btn ? [btn] : []).forEach(function (b) {
        if (b.type !== 'submit' || b.disabled) return;
        b.disabled = true; locked.push(b);
      });
      if (btn) { btn.classList.add('is-busy'); btn.setAttribute('aria-busy', 'true'); }
    }, 0);
    var done = function () {
      clearTimeout(t); clearTimeout(f._cySafety); f.removeAttribute('data-busy'); f._cyDone = null;
      locked.forEach(function (b) { b.disabled = false; });
      if (btn) { btn.classList.remove('is-busy'); btn.removeAttribute('aria-busy'); }
    };
    f._cyDone = done;
    return done;
  }
  /* برای فرم‌های AJAX: var done = ClassyarBusy(form, btn); ... در complete صدا زده شود. */
  window.ClassyarBusy = busyStart;
  document.addEventListener('submit', function (ev) {
    var f = ev.target; if (f && f.getAttribute && f.getAttribute('data-busy') === '1') { ev.preventDefault(); ev.stopImmediatePropagation(); }
  }, true);
  window.addEventListener('submit', function (ev) {   // آخرین مرحلهٔ bubble: preventDefault دیگران دیده می‌شود
    var f = ev.target, btn = ev.submitter || null;
    if (ev.defaultPrevented || !f || !f.matches || f.matches('[data-no-busy],[data-export],[download]')) return;
    var method = (btn && btn.getAttribute('formmethod')) || f.getAttribute('method') || 'get';
    var target = (btn && btn.getAttribute('formtarget')) || f.getAttribute('target') || '';
    if (method.toLowerCase() !== 'post' || target === '_blank') return;   // GET و دانلودها دست‌نخورده
    var done = busyStart(f, btn);
    f._cySafety = setTimeout(done, 120000);   // اگر پاسخ، صفحه را عوض نکرد
  });
  window.addEventListener('pageshow', function () {   // برگشت با دکمهٔ Back
    $$('form[data-busy]').forEach(function (f) { if (f._cyDone) f._cyDone(); });
  });

  document.addEventListener('submit', function (ev) {
    var f = ev.target; if (!f || !f.matches || !f.matches('form[data-confirm]')) return;
    if (f.dataset.confirmed === '1') { f.dataset.confirmed = ''; return; }
    ev.preventDefault();
    window.classyarConfirm(f.getAttribute('data-confirm'), { tone: f.getAttribute('data-confirm-tone') }).then(function (ok) { if (!ok) return; f.dataset.confirmed = '1'; if (f.requestSubmit) f.requestSubmit(); else f.submit(); });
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

  /* ---------- منو: دسته‌ها و جمع‌شدن (3.17.0) ---------- */
  var deskMq = window.matchMedia ? matchMedia('(min-width:1024px)') : null;
  function isDesk() { return deskMq ? deskMq.matches : window.innerWidth >= 1024; }
  function isTop() { return isDesk() && root.getAttribute('data-layout') === 'topbar'; }
  function closedGroups() { try { var v = JSON.parse(localStorage.getItem('cy_navclosed') || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; } }
  function syncNav() {
    var top = isTop();
    $$('[data-navgroup]').forEach(function (b) { var g = b.closest('.cy-nav-group'); b.setAttribute('aria-expanded', String(top ? g.classList.contains('is-open') : !g.classList.contains('is-closed'))); });
    var c = root.getAttribute('data-sidebar') === 'collapsed', label = c ? 'باز کردن منو' : 'جمع کردن منو';
    $$('[data-collapse]').forEach(function (b) { b.setAttribute('aria-label', label); b.setAttribute('title', label + ' (B)'); b.setAttribute('aria-expanded', String(!c)); });
  }
  function closeNavMenus(except) { $$('.cy-nav-group.is-open').forEach(function (g) { if (g !== except) g.classList.remove('is-open', 'is-flip'); var b = g.querySelector('[data-navgroup]'); if (b) b.setAttribute('aria-expanded', 'false'); }); }
  function toggleGroup(btn) {
    var g = btn.closest('.cy-nav-group');
    if (isTop()) {
      closeNavMenus(g); g.classList.remove('is-flip');
      if (g.classList.toggle('is-open')) { var r = g.querySelector('.cy-nav-items').getBoundingClientRect(); if (r.left < 8 || r.right > window.innerWidth - 8) g.classList.add('is-flip'); }
    } else {
      g.classList.toggle('is-closed');
      try { localStorage.setItem('cy_navclosed', JSON.stringify($$('.cy-nav-group.is-closed').map(function (x) { return x.getAttribute('data-group'); }))); } catch (e) {}
    }
    syncNav();
  }
  function toggleSidebar() {
    if (!isDesk() || root.getAttribute('data-layout') === 'topbar') return;
    var c = root.getAttribute('data-sidebar') === 'collapsed' ? '' : 'collapsed';
    if (c) root.setAttribute('data-sidebar', c); else root.removeAttribute('data-sidebar');
    try { localStorage.setItem('cy_sidebar', c); } catch (e) {}
    syncNav();
  }
  function initNav() {
    var closed = closedGroups();
    $$('.cy-nav-group').forEach(function (g) { if (!g.classList.contains('has-active') && closed.indexOf(g.getAttribute('data-group')) > -1) g.classList.add('is-closed'); });
    syncNav();
  }
  if (deskMq && deskMq.addEventListener) deskMq.addEventListener('change', function () { closeNavMenus(); drawer(false); syncNav(); });
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (t.closest('#cyBurger') || t.closest('[data-drawer]')) { drawer(!root.classList.contains('cy-drawer')); return; }
    if (t.closest('.cy-scrim') || (t.closest('.cy-nav-item') && root.classList.contains('cy-drawer'))) drawer(false);
    var ng = t.closest('[data-navgroup]');
    closeNavMenus(t.closest('.cy-nav-group'));
    if (ng) { $$('.cy-dd.is-open').forEach(function (o) { o.classList.remove('is-open'); }); toggleGroup(ng); return; }
    if (t.closest('[data-collapse]')) { toggleSidebar(); return; }
    var dd = t.closest('.cy-dd'); $$('.cy-dd.is-open').forEach(function (o) { if (o !== dd) o.classList.remove('is-open'); });
    if (dd && t.closest('[data-dd]')) dd.classList.toggle('is-open');
    if (t.closest('.theme-toggle')) cycleMode();
    var cp = t.closest('[data-copy]'); if (cp && navigator.clipboard) navigator.clipboard.writeText(cp.getAttribute('data-copy')).then(function () { toast('کپی شد.', 'success'); });
    if (t.closest('[data-open-palette]')) openPalette();
  });
  var topbar = $q('.cy-topbar'); if (topbar) { var sc = function () { topbar.classList.toggle('is-scrolled', window.scrollY > 6); }; window.addEventListener('scroll', sc, { passive: true }); sc(); }

  /* ---------- tooltip یکدست برای کنترل‌های کلیدی (3.17.0) ---------- */
  var TIP_SEL = '.cy-topbar .cy-iconbtn,.cy-topbar .theme-toggle,[data-collapse],[data-tip],.cy-sidebar .cy-nav-item[title],.cy-main button[title],.cy-main a[title]';
  var tipBox, tipEl, tipTimer, tipLast = 0;
  function tipText(el) {
    if (el.matches('.cy-search-btn')) return 'جستجو و فرمان‌ها (Ctrl+K)';
    if (el.matches('.theme-toggle')) return el.getAttribute('aria-label') + ' (T)';
    if (el.matches('.cy-nav-item') && !(isDesk() && !isTop() && root.getAttribute('data-sidebar') === 'collapsed')) return '';
    return el.getAttribute('data-tip') || el.getAttribute('data-cy-title') || el.getAttribute('aria-label') || '';
  }
  function tipHide() {
    clearTimeout(tipTimer);
    if (!tipEl) return;
    if (tipEl.hasAttribute('data-cy-title')) { if (!tipEl.hasAttribute('title')) tipEl.setAttribute('title', tipEl.getAttribute('data-cy-title')); tipEl.removeAttribute('data-cy-title'); }
    if (tipBox && !tipBox.hidden) { tipBox.hidden = true; tipLast = Date.now(); }
    tipEl = null;
  }
  function tipShow() {
    var el = tipEl; if (!el || !el.isConnected) return;
    var dd = el.closest('.cy-dd'), text = tipText(el);
    if (!text || (dd && dd.classList.contains('is-open'))) return;
    if (!tipBox) { tipBox = document.createElement('div'); tipBox.className = 'cy-tip'; tipBox.setAttribute('role', 'tooltip'); document.body.appendChild(tipBox); }
    tipBox.textContent = text; tipBox.hidden = false;
    var r = el.getBoundingClientRect(), w = tipBox.offsetWidth, h = tipBox.offsetHeight, x = r.left + (r.width - w) / 2, y = r.bottom + 8;
    if (el.closest('.cy-sidebar') && !isTop()) { x = r.left - w - 8; y = r.top + (r.height - h) / 2; }
    else if (el.matches('.cy-dock-tab')) { x = r.right + 8; y = r.top + (r.height - h) / 2; }
    if (y + h > window.innerHeight - 4) y = r.top - h - 8;
    tipBox.style.left = Math.max(4, Math.min(x, window.innerWidth - w - 4)) + 'px'; tipBox.style.top = Math.max(4, y) + 'px';
  }
  function tipArm(el) {
    if (el === tipEl) return;
    tipHide(); if (!el) return;
    tipEl = el;
    if (el.hasAttribute('title')) { el.setAttribute('data-cy-title', el.getAttribute('title')); el.removeAttribute('title'); }
    tipTimer = setTimeout(tipShow, Date.now() - tipLast < 400 ? 40 : 300);
  }
  document.addEventListener('pointerover', function (e) { if (e.pointerType === 'mouse') tipArm(e.target.closest ? e.target.closest(TIP_SEL) : null); });
  document.addEventListener('focusin', function (e) { var el = e.target.closest && e.target.closest(TIP_SEL), vis = false; try { vis = !!el && el.matches(':focus-visible'); } catch (x) {} if (vis) tipArm(el); });
  document.addEventListener('focusout', tipHide);
  document.addEventListener('pointerdown', tipHide, true);
  document.addEventListener('keydown', tipHide, true);
  window.addEventListener('scroll', tipHide, { passive: true, capture: true });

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
    extraCommands(c);
    return c;
  }
  /* فرمان‌های تکمیلی (3.17.0). more = فقط هنگام جستجو نشان داده می‌شود. دسترسی از روی منوی فیلترشدهٔ سرور تشخیص داده می‌شود. */
  function extraCommands(c) {
    function add(t, g, i, k, act, more) { var o = { t: t, g: g, i: i, k: k, more: more }; if (typeof act === 'string') o.u = act; else o.run = act; c.push(o); }
    var has = {}; (CY.nav || []).forEach(function (n) { has[String(n.u).slice(CY.base.length + 1)] = true; });
    var press = function (sel) { return function () { var b = $q(sel); if (b) b.click(); }; };
    var setPref = function (p) { return function () { applyPrefs(p); savePrefs(p); syncNav(); }; };
    var user = CY.user && CY.user.id;
    add('حالت روشن', 'ظاهر', 'sun', 'تم light', setPref({ mode: 'light' }), true);
    add('حالت تیره', 'ظاهر', 'moon', 'تم dark شب', setPref({ mode: 'dark' }), true);
    add('حالت خودکار', 'ظاهر', 'monitor', 'تم auto سیستم', setPref({ mode: 'auto' }), true);
    add('چیدمان منوی کناری', 'ظاهر', 'sidebar', 'layout sidebar', setPref({ layout: 'sidebar' }), true);
    add('چیدمان نوار بالا', 'ظاهر', 'topbar', 'layout topbar', setPref({ layout: 'topbar' }), true);
    if (has.settings) [['general', 'عمومی'], ['academic', 'آموزشی'], ['auth', 'ورود'], ['appearance', 'ظاهر'], ['moodle', 'مودل و LTI'], ['finance', 'مالی'], ['connections', 'اتصال‌ها'], ['updates', 'آپدیت'], ['system', 'سلامت سامانه']]
      .forEach(function (s) { add('تنظیمات: ' + s[1], 'تنظیمات', 'settings', 'setting ' + s[0], CY.base + '/settings?tab=' + s[0], true); });
    if (has.users) add('کاربران ثبت‌نشده از مودل', 'صفحه‌ها', 'users', 'unregistered مودل', CY.base + '/users/unregistered', true);
    if (has.finance) add('فاکتورهای ترم', 'صفحه‌ها', 'wallet', 'invoice چاپ مالی', CY.base + '/finance/invoices', true);
    $$('.cy-term select option').forEach(function (o) {
      if (o.selected) return;
      add('تغییر ترم به ' + o.textContent.trim(), 'ترم', 'calendar', 'ترم term', function () { var s = o.parentNode; s.value = o.value; s.dispatchEvent(new Event('change')); }, true);
    });
    if (user) {
      if (window.ClassyarMsg && window.ClassyarMsg.toggle) add('نمایش / پنهان کردن پنل پیام‌ها', 'اقدام‌ها', 'chat', 'گفتگو dock', window.ClassyarMsg.toggle);
      add('همهٔ اعلان‌ها خوانده شد', 'اقدام‌ها', 'check', 'notification اعلان', press('[data-notif-all]'), true);
      if ($q('form[action$="/logout"]')) add('خروج از حساب', 'اقدام‌ها', 'logout', 'logout sign out', function () { $q('form[action$="/logout"]').submit(); }, true);
      if ($q('.cy-impersonate form')) add('بازگشت به حساب مدیر', 'اقدام‌ها', 'user', 'impersonate', function () { $q('.cy-impersonate form').submit(); });
    }
    add('چاپ همین صفحه', 'این صفحه', 'printer', 'print پرینت', function () { window.print(); }, true);
    add('کپی نشانی همین صفحه', 'این صفحه', 'clipboard', 'copy link لینک', function () { if (navigator.clipboard) navigator.clipboard.writeText(location.href).then(function () { toast('کپی شد.', 'success'); }); }, true);
    add('رفتن به بالای صفحه', 'این صفحه', 'home', 'top ابتدا', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); }, true);
  }
  /* گفتگوهای اخیر در پالت (با همان کش پنل کناری) */
  function palChats() {
    if (!window.ClassyarMsg) return;
    window.ClassyarMsg.conversations().then(function (items) {
      if (!pal || pal.hidden || palCmds.some(function (c) { return c.chat; })) return;
      items.slice(0, 15).forEach(function (m) { palCmds.push({ t: 'گفتگو با ' + m.name, g: 'گفتگوهای اخیر', i: 'chat', k: 'پیام message', u: CY.base + '/messages?with=' + m.id, more: true, chat: true }); });
      if (palIn.value.trim()) { var keep = palSel; palRender(); if (keep < palItems.length) palMove(keep); }
    }).catch(function () {});
  }
  function score(c, q) { var t = norm(c.t), k = norm(c.k), g = norm(c.g), ws = q.split(/\s+/).filter(Boolean), s = 0; for (var i = 0; i < ws.length; i++) { var p = t.indexOf(ws[i]); if (p === 0) s += 4; else if (p > 0) s += 3; else if (k.indexOf(ws[i]) >= 0) s += 2; else if (g.indexOf(ws[i]) >= 0) s += 1; else return 0; } return s; }
  function palRender() {
    var q = norm(palIn.value.trim()); palItems = palCmds.filter(function (c) { return q || !c.more; }).map(function (c) { return { c: c, s: q ? score(c, q) : 1 }; }).filter(function (x) { return x.s > 0; }).sort(function (a, b) { return b.s - a.s; }).map(function (x) { return x.c; }).slice(0, 40).concat(palRemote.items);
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
    palCmds = palCommands(); pal.hidden = false; palIn.value = ''; palSearch(); palRender(); dlgOpen(pal, { close: closePalette, focus: palIn }); palIn.focus(); palChats();
  }
  function closePalette() { if (pal) { pal.hidden = true; dlgClosed(pal); } }
  function helpModal() {
    var m = document.createElement('div'); m.className = 'cy-modal';
    m.innerHTML = '<div class="cy-modal-box sm"><h3 style="margin:0 0 .8rem;font-weight:800">میان‌برهای صفحه‌کلید</h3><div style="display:grid;gap:.5rem;font-size:.88rem"><div><span class="cy-kbd">Ctrl</span> + <span class="cy-kbd">K</span> یا <span class="cy-kbd">/</span> — جستجو و پالت فرمان</div><div><span class="cy-kbd">T</span> — تغییر حالت روشن/تیره</div><div><span class="cy-kbd">B</span> — جمع‌کردن منوی کناری</div><div><span class="cy-kbd">M</span> — پنل پیام‌ها</div><div><span class="cy-kbd">?</span> — همین راهنما</div><div><span class="cy-kbd">Esc</span> — بستن</div></div></div>';
    m.setAttribute('role', 'dialog'); m.setAttribute('aria-modal', 'true'); m.setAttribute('aria-label', 'میان‌برهای صفحه‌کلید');
    document.body.appendChild(m);
    function close() { m.remove(); dlgClosed(m); }
    m.addEventListener('mousedown', function (e) { if (e.target === m) close(); });
    dlgOpen(m, { close: close });
  }
  function typing(e) { var t = e.target; return t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable); }
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && (e.code === 'KeyK' || e.key === 'k' || e.key === 'K')) { e.preventDefault(); openPalette(); return; }
    if (e.key === 'Escape') { closePalette(); drawer(false); closeNavMenus(); syncNav(); }
    if (typing(e) || e.ctrlKey || e.metaKey || e.altKey) return;
    if (e.key === '/') { e.preventDefault(); openPalette(); }
    else if (e.key === '?' || e.key === '؟') helpModal();
    else if (e.key === 't' || e.key === 'T') cycleMode();
    else if ((e.key === 'm' || e.key === 'M') && window.ClassyarMsg && window.ClassyarMsg.toggle) { e.preventDefault(); window.ClassyarMsg.toggle(); }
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

  /* ---------- PWA: داخل iframe مودل ثبت نمی‌شود ---------- */
  function registerSw() {
    if (!('serviceWorker' in navigator) || !window.isSecureContext || window.top !== window.self || !CY.base) return;
    navigator.serviceWorker.register(CY.base + '/sw.js', { scope: CY.base + '/' }).catch(function () {});
  }

  /* ---------- تب فعال در نوار افقی (موبایل) دیده شود؛ فقط خود نوار اسکرول می‌خورد ---------- */
  function revealActiveTab() {
    $$('.cy-subnav').forEach(function (nav) {
      var a = nav.querySelector('[aria-current]');
      if (!a || nav.scrollWidth <= nav.clientWidth) return;
      var n = nav.getBoundingClientRect(), r = a.getBoundingClientRect();
      nav.scrollLeft += (r.left + r.width / 2) - (n.left + n.width / 2);
    });
  }

  /* ---------- راه‌اندازی ---------- */
  function boot() {
    syncToggles();
    initCollapsibles();
    if (CY.flash) CY.flash.forEach(function (f) { toast(f.message, f.type); });
    try { var c = localStorage.getItem('cy_sidebar'); if (c === 'collapsed' && !root.getAttribute('data-sidebar')) root.setAttribute('data-sidebar', 'collapsed'); } catch (e) {}
    initNav();
    initAppearance(); loaderHide();
    registerSw();
    revealActiveTab();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
