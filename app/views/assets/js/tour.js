/* تور اولین ورود: قدم‌هایی که هدفشان روی صفحه دیده نمی‌شود رد می‌شوند. */
(function () {
  'use strict';
  var CY = window.CY || {};
  if (!CY.user || !CY.user.id) return;
  var STEPS = [
    { t: 'به کلاسیار خوش آمدید', d: 'در چند قدم کوتاه بخش‌های اصلی را می‌بینید. هر وقت خواستید می‌توانید رد کنید.' },
    { s: ['#cySidebar', '#cyBurger'], t: 'منوی اصلی', d: 'همهٔ بخش‌هایی که به آن‌ها دسترسی دارید اینجاست.' },
    { s: ['.cy-nav-item[href$="/enroll"]', '.cy-bottombar a[href$="/enroll"]'], t: 'ثبت‌نام کلاس‌ها', d: 'کلاس‌های ترم را از اینجا انتخاب کنید.' },
    { s: ['.cy-search-btn'], t: 'جستجوی سریع', d: 'با Ctrl+K (در مک ⌘K) صفحه‌ها و موارد مجاز را سریع پیدا کنید.' },
    { s: ['.cy-msg-link'], t: 'پیام‌ها', d: 'گفتگوهای شما اینجاست.' },
    { s: ['[data-notif-bell]'], t: 'اعلان‌ها', d: 'خبرهای مدرسه و تغییرات ثبت‌نام اینجا دیده می‌شود.' },
    { s: ['.theme-toggle'], t: 'حالت نمایش', d: 'روشن، تیره یا خودکار.' },
    { s: ['[aria-label="منوی کاربر"]'], t: 'منوی شما', d: 'ظاهر، خروج و «مشاهدهٔ دوبارهٔ راهنما» اینجاست.' }
  ];
  var el, hole, box, steps, at, before;

  function visible(sels) {
    for (var i = 0; i < sels.length; i++) {
      var e = document.querySelector(sels[i]);
      if (!e) continue;
      var r = e.getBoundingClientRect();
      if (r.width && r.height && r.right > 1 && r.left < window.innerWidth - 1 && getComputedStyle(e).visibility !== 'hidden') return e;
    }
    return null;
  }
  function node(tag, txt, cls) { var e = document.createElement(tag); if (txt) e.textContent = txt; if (cls) e.className = cls; return e; }
  function btn(txt, cls, fn) { var b = node('button', txt, 'cy-btn ' + cls); b.type = 'button'; b.addEventListener('click', fn); return b; }

  function place() {
    if (!el) return;
    var s = steps[at], target = s.s ? visible(s.s) : null, W = window.innerWidth, H = window.innerHeight;
    el.classList.toggle('is-center', !target); hole.hidden = !target;
    var bw = box.offsetWidth, bh = box.offsetHeight, x = (W - bw) / 2, y = (H - bh) / 2;
    if (target) {
      var r = target.getBoundingClientRect(), top = Math.max(4, r.top - 4), bottom = Math.min(H - 4, r.bottom + 4);
      hole.style.cssText = 'left:' + (r.left - 4) + 'px;top:' + top + 'px;width:' + (r.width + 8) + 'px;height:' + (bottom - top) + 'px';
      x = r.left + r.width / 2 - bw / 2;
      if (bottom + bh + 12 < H) y = bottom + 10;
      else if (top - bh - 12 > 0) y = top - bh - 10;
      else x = r.left > W / 2 ? r.left - bw - 12 : r.right + 12;   // هدف بلند (سایدبار): کنار آن
    }
    box.style.left = Math.max(12, Math.min(W - bw - 12, x)) + 'px';
    box.style.top = Math.max(12, Math.min(H - bh - 12, y)) + 'px';
  }

  function show(i) {
    at = i;
    var s = steps[at], last = at === steps.length - 1;
    box.textContent = '';
    var h = node('h3', s.t); h.id = 'cyTourTitle';
    box.appendChild(h); box.appendChild(node('p', s.d));
    var a = node('div', '', 'cy-tour-actions');
    a.appendChild(node('small', (at + 1).toLocaleString('fa-IR') + ' از ' + steps.length.toLocaleString('fa-IR')));
    if (!last) a.appendChild(btn('رد کردن', 'cy-btn-ghost', finish));
    if (at > 0) a.appendChild(btn('قبلی', 'cy-btn-ghost', function () { show(at - 1); }));
    var next = btn(last ? 'پایان' : 'بعدی', 'cy-grad-success', function () { if (last) finish(); else show(at + 1); });
    a.appendChild(next); box.appendChild(a);
    place(); next.focus();
  }

  function keys(e) {
    e.stopPropagation();   // میان‌برهای برنامه هنگام تور غیرفعال‌اند
    if ((e.ctrlKey || e.metaKey) && e.code === 'KeyK') e.preventDefault();
    if (e.key === 'Escape') { e.preventDefault(); finish(); }
    if (e.key === 'Tab') {
      var f = box.querySelectorAll('button'), i = Array.prototype.indexOf.call(f, document.activeElement);
      e.preventDefault(); f[(i + (e.shiftKey ? f.length - 1 : 1)) % f.length].focus();
    }
  }

  function start() {
    if (el) return;
    document.documentElement.classList.remove('cy-drawer');
    Array.prototype.forEach.call(document.querySelectorAll('.cy-dd.is-open'), function (d) { d.classList.remove('is-open'); });
    steps = STEPS.filter(function (s) { return !s.s || visible(s.s); });
    before = document.activeElement;
    el = node('div', '', 'cy-tour'); hole = node('div', '', 'cy-tour-hole'); box = node('div', '', 'cy-tour-box');
    box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true'); box.setAttribute('aria-labelledby', 'cyTourTitle');
    el.appendChild(hole); el.appendChild(box); document.body.appendChild(el);
    window.addEventListener('keydown', keys, true);
    window.addEventListener('resize', place);
    window.addEventListener('scroll', place, true);
    show(0);
  }

  function finish() {
    if (!el) return;
    el.remove(); el = null;
    window.removeEventListener('keydown', keys, true);
    window.removeEventListener('resize', place);
    window.removeEventListener('scroll', place, true);
    if (before && before.focus) before.focus();
    var b = new URLSearchParams(); b.append(CY.csrf.field, CY.csrf.token);
    fetch(CY.base + '/tour/seen', { method: 'POST', body: b, credentials: 'same-origin', keepalive: true, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).catch(function () {});
  }

  CY.startTour = start;
  document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('[data-tour-start]')) { e.preventDefault(); start(); } });
  function auto() { if (CY.tour) setTimeout(start, 600); }
  if (document.readyState === 'complete') auto(); else window.addEventListener('load', auto);
})();
