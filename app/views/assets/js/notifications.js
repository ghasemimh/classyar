/* اعلان‌ها: زنگوله، فهرست، خوانده‌شدن و polling سبک. متن‌ها فقط با textContent درج می‌شوند. */
(function () {
  'use strict';
  var CY = window.CY || {};
  if (!CY.user || !CY.user.id) return;
  var base = CY.base + '/notifications';
  var latest = -1, msgLatest = -1, timer, delay = 0, stopped = false, busy = false;
  var every = /\/enroll(\/|$)/.test(location.pathname) ? 10000 : 25000;

  function $(s) { return document.querySelector(s); }
  function all(s) { return Array.prototype.slice.call(document.querySelectorAll(s)); }

  function request(url, data) {
    var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, sent;
    if (data) {
      var b = new URLSearchParams(); b.append(CY.csrf.field, CY.csrf.token);
      Object.keys(data).forEach(function (k) { b.append(k, data[k]); });
      sent = fetch(url, { method: 'POST', credentials: 'same-origin', headers: headers, body: b, keepalive: true });
    } else {
      sent = fetch(url, { credentials: 'same-origin', headers: headers });
    }
    return sent.then(function (r) {
      if (r.status === 401 || r.status === 403 || r.status === 409 || r.status === 419) stopped = true;
      return r.json().then(function (j) { if (!j.success) throw new Error(j.msg); return j; });
    });
  }

  function badge(n) {
    all('[data-notif-count]').forEach(function (el) { el.hidden = !n; el.textContent = n > 99 ? '۹۹+' : Number(n).toLocaleString('fa-IR'); });
  }

  function node(tag, text, cls) { var e = document.createElement(tag); if (text) e.textContent = text; if (cls) e.className = cls; return e; }

  function item(n) {
    var el = node('button', '', 'cy-notif-item' + (n.read ? '' : ' is-unread'));
    el.type = 'button';
    el.appendChild(node('b', n.title));
    if (n.body) el.appendChild(node('span', n.body));
    el.appendChild(node('small', n.time + (n.broadcast ? ' · همگانی' : '')));
    el.addEventListener('click', function () {
      var go = function () { if (n.link) location.href = CY.base + '/' + n.link; };
      if (n.read) return go();
      request(base + '/read', { id: n.id }).then(function (j) { n.read = true; el.classList.remove('is-unread'); badge(j.unread); go(); }).catch(go);
    });
    return el;
  }

  function load(box, before) {
    if (!before) box.textContent = '';
    request(base + '/list' + (before ? '?before=' + before : '')).then(function (j) {
      if (!before) box.textContent = '';
      j.items.forEach(function (n) { box.appendChild(item(n)); });
      if (!box.childNodes.length) box.appendChild(node('div', 'اعلانی ندارید.', 'cy-notif-empty'));
      badge(j.unread);
      if (box.getAttribute('data-notif-list') === 'page') {
        var more = $('[data-notif-more]');
        if (more) { more.hidden = !j.more; more.onclick = function () { more.hidden = true; load(box, j.items[j.items.length - 1].id); }; }
      }
    }).catch(function () { if (!before) { box.textContent = ''; box.appendChild(node('div', 'دریافت اعلان‌ها ممکن نشد.', 'cy-notif-empty')); } });
  }

  function schedule() {
    clearTimeout(timer);
    if (!stopped && !document.hidden) timer = setTimeout(poll, delay || every);
  }

  function poll() {
    if (busy || stopped) return;
    busy = true;
    request(base + '/poll?after=' + latest).then(function (j) {
      delay = 0;
      badge(j.unread);
      j.items.slice().reverse().forEach(function (n) {
        if (window.ClassyarUI) window.ClassyarUI.toast(n.title + (n.body ? ' — ' + n.body : ''), 'info');
        document.dispatchEvent(new CustomEvent('cy:notification', { detail: n }));
      });
      latest = j.latest;
      if (j.messages) {
        all('[data-msg-count]').forEach(function (el) { var u = j.messages.unread; el.hidden = !u; el.textContent = u > 99 ? '۹۹+' : Number(u).toLocaleString('fa-IR'); });
        if (msgLatest >= 0 && j.messages.latest > msgLatest) {
          if (!$('[data-messages]') && window.ClassyarUI) window.ClassyarUI.toast('پیام تازه دارید.', 'info');
          document.dispatchEvent(new CustomEvent('cy:messages'));
        }
        msgLatest = j.messages.latest;
      }
      var page = $('[data-notif-list="page"]');
      if (j.items.length && page) load(page);
    }).catch(function () { delay = Math.min(120000, (delay || every) * 2); })
      .then(function () { busy = false; schedule(); });
  }

  function init() {
    var page = $('[data-notif-list="page"]');
    if (page) load(page);
    var bell = $('[data-notif-bell]');
    if (bell) bell.addEventListener('click', function () { load($('[data-notif-list="menu"]')); });
    all('[data-notif-all]').forEach(function (b) {
      b.addEventListener('click', function () {
        request(base + '/read-all', {}).then(function (j) {
          badge(j.unread);
          all('.cy-notif-item.is-unread').forEach(function (e) { e.classList.remove('is-unread'); });
          if (page) load(page);
        }).catch(function () { if (window.ClassyarUI) window.ClassyarUI.toast('انجام نشد.', 'error'); });
      });
    });
    var sel = $('[data-audience]');
    if (sel) {
      var sync = function () { all('[data-for]').forEach(function (l) { l.hidden = l.getAttribute('data-for') !== sel.value; }); };
      sel.addEventListener('change', sync); sync();
    }
    document.addEventListener('visibilitychange', function () { if (document.hidden) clearTimeout(timer); else poll(); });
    poll();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
