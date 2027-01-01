/* پنل کناری پیام‌ها (3.17.0): فهرست گفتگو، پیش‌نمایش با hover و پاسخ سریع. متن‌ها فقط با textContent درج می‌شوند. */
(function () {
  'use strict';
  var CY = window.CY || {};
  if (!CY.user || !CY.user.id || document.querySelector('.cy-impersonate')) return;
  var base = CY.base + '/messages';
  var LIST_TTL = 20000, THREAD_TTL = 30000;
  var list = null, listAt = 0, listJob = null, threads = {}, jobs = {}, drafts = {};

  /* گزینه‌های fetch باید literal باشند تا تست قرارداد CSRF بتواند بررسی‌شان کند. */
  function request(url, data) {
    var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, sent;
    if (data) {
      var b = new URLSearchParams(); b.append(CY.csrf.field, CY.csrf.token);
      Object.keys(data).forEach(function (k) { b.append(k, data[k]); });
      sent = fetch(url, { method: 'POST', credentials: 'same-origin', headers: headers, body: b });
    } else {
      sent = fetch(url, { credentials: 'same-origin', headers: headers });
    }
    return sent.then(function (r) { return r.json(); }).then(function (j) { if (!j.success) throw new Error(j.msg); return j; });
  }
  function loadList(force) {
    if (!force && list && Date.now() - listAt < LIST_TTL) return Promise.resolve(list);
    if (!listJob) listJob = request(base + '/conversations').then(function (j) { list = j.items; listAt = Date.now(); listJob = null; return list; }, function (e) { listJob = null; throw e; });
    return listJob;
  }
  function loadThread(id) {
    var c = threads[id];
    if (c && Date.now() - c.at < THREAD_TTL) return Promise.resolve(c);
    if (!jobs[id]) jobs[id] = request(base + '/thread?with=' + id).then(function (j) { delete jobs[id]; j.at = Date.now(); threads[id] = j; return j; }, function (e) { delete jobs[id]; throw e; });
    return jobs[id];
  }
  var api = window.ClassyarMsg = { conversations: loadList, toggle: null };

  /* پنل بیرون از صفحهٔ پیام‌ها (دسکتاپ و موبایل) */
  if (document.querySelector('[data-messages]')) return;

  function node(tag, txt, cls) { var e = document.createElement(tag); if (txt) e.textContent = txt; if (cls) e.className = cls; return e; }
  function fa(n) { return n > 99 ? '۹۹+' : Number(n).toLocaleString('fa-IR'); }

  var tab = node('button', '', 'cy-dock-tab'); tab.type = 'button';
  tab.setAttribute('aria-label', 'پنل پیام‌ها'); tab.setAttribute('aria-expanded', 'false'); tab.setAttribute('data-tip', 'پیام‌ها (M)');
  tab.innerHTML = '<svg class="cy-i"><use href="#i-chat"/></svg>';
  var count = node('span', '', 'cy-notif-count'); count.setAttribute('data-msg-count', ''); count.hidden = true;
  var head = document.querySelector('.cy-topbar [data-msg-count]');
  if (head && !head.hidden) { count.textContent = head.textContent; count.hidden = false; }
  tab.appendChild(count);

  var dock = node('div', '', 'cy-dock'); dock.hidden = true; dock.setAttribute('role', 'dialog'); dock.setAttribute('aria-label', 'پیام‌ها');
  var side = node('div', '', 'cy-dock-side');
  var top = node('div', '', 'cy-dock-head'); top.appendChild(node('b', 'پیام‌ها'));
  var all = node('a', 'صفحهٔ بزرگ پیام‌رسان', 'cy-btn cy-btn-sm cy-grad-success cy-dock-full'); all.href = base; top.appendChild(all);
  var close = node('button', '×', 'cy-dock-x'); close.type = 'button'; close.setAttribute('aria-label', 'بستن'); top.appendChild(close);
  var find = node('input', '', 'cy-input'); find.type = 'search'; find.placeholder = 'جستجوی گفتگو…'; find.setAttribute('aria-label', 'جستجوی گفتگو');
  var rows = node('div', '', 'cy-dock-rows');
  side.appendChild(top); side.appendChild(find); side.appendChild(rows);
  var detail = node('div', '', 'cy-dock-detail'); detail.hidden = true;
  dock.appendChild(side); dock.appendChild(detail);
  document.body.appendChild(tab); document.body.appendChild(dock);

  var pinned = false, inTimer, outTimer, peekTimer, shown = 0;

  function busy() { return dock.contains(document.activeElement) || (shown && (drafts[shown] || '').trim() !== ''); }
  function setOpen(on) {
    clearTimeout(inTimer); clearTimeout(outTimer);
    if (!on) { pinned = false; clearTimeout(peekTimer); shown = 0; detail.hidden = true; dock.classList.remove('has-detail'); }
    if (dock.hidden === !on) return;
    dock.hidden = !on; tab.setAttribute('aria-expanded', String(on));
    if (on) refresh(false);
  }
  function refresh(force) {
    if (!list) rows.replaceChildren(node('div', 'در حال دریافت…', 'cy-msg-empty'));
    loadList(force).then(render).catch(function (e) { rows.replaceChildren(node('div', e.message || 'ارتباط برقرار نشد.', 'cy-msg-empty')); });
  }
  function render() {
    var term = find.value.trim().toLowerCase(), focused = document.activeElement && document.activeElement.getAttribute('data-conv');
    rows.textContent = '';
    (list || []).filter(function (c) { return !term || (c.name + ' ' + c.preview).toLowerCase().indexOf(term) >= 0; }).forEach(function (c) {
      var b = node('button', '', 'cy-msg-conv' + (c.id === shown ? ' is-active' : '')); b.type = 'button'; b.setAttribute('data-conv', c.id);
      var h = node('b'); h.appendChild(node('span', c.name)); if (c.unread) h.appendChild(node('i', fa(c.unread)));
      b.appendChild(h); b.appendChild(node('span', c.preview)); b.appendChild(node('small', c.time));
      b.addEventListener('pointerenter', function (e) { if (e.pointerType !== 'mouse') return; clearTimeout(peekTimer); peekTimer = setTimeout(function () { if (!detail.contains(document.activeElement)) peek(c); }, 140); });
      b.addEventListener('pointerleave', function () { clearTimeout(peekTimer); });
      b.addEventListener('click', function () { clearTimeout(peekTimer); pinned = true; peek(c); });
      rows.appendChild(b);
      if (focused === String(c.id)) b.focus();
    });
    if (!rows.firstChild) rows.appendChild(node('div', term ? 'گفتگویی پیدا نشد.' : 'هنوز گفتگویی ندارید.', 'cy-msg-empty'));
  }

  function peek(c) {
    if (shown === c.id && !detail.hidden) return;
    shown = c.id; detail.hidden = false; dock.classList.add('has-detail');
    Array.prototype.forEach.call(rows.children, function (r) { r.classList.toggle('is-active', r.getAttribute('data-conv') === String(c.id)); });
    detail.replaceChildren(node('div', 'در حال دریافت…', 'cy-msg-empty'));
    loadThread(c.id).then(function (t) { if (shown === c.id) drawDetail(c, t); })
      .catch(function (e) { if (shown === c.id) { shown = 0; detail.replaceChildren(node('div', e.message || 'گفتگو باز نشد.', 'cy-msg-empty')); } });
  }
  function drawDetail(c, t) {
    var h = node('div', '', 'cy-dock-head'); h.appendChild(node('b', t.name));
    var back = node('button', 'بازگشت', 'cy-dock-back'); back.type = 'button';
    back.addEventListener('click', function () { shown = 0; detail.hidden = true; dock.classList.remove('has-detail'); render(); });
    h.insertBefore(back, h.firstChild);
    var open = node('a', 'باز کردن در صفحهٔ بزرگ'); open.href = base + '?with=' + c.id; h.appendChild(open);
    var meta = node('small', 'آخرین پیام: ' + c.time + (c.unread ? ' · ' + fa(c.unread) + ' خوانده‌نشده' : ''), 'cy-dock-meta');
    var body = node('div', '', 'cy-msg-body cy-dock-body');
    fill(body, t);
    detail.replaceChildren(h, meta, body);
    if (t.canSend) {
      var form = node('div', '', 'cy-msg-compose');
      var text = node('textarea', '', 'cy-input'); text.rows = 2; text.maxLength = 2000; text.placeholder = 'پاسخ سریع…'; text.setAttribute('aria-label', 'پاسخ سریع'); text.value = drafts[c.id] || '';
      var send = node('button', 'ارسال', 'cy-btn cy-btn-sm cy-grad-success'); send.type = 'button';
      var go = function () {
        var v = text.value.trim(); if (!v || send.disabled) return;
        send.disabled = true;
        request(base + '/send', { to: c.id, body: v }).then(function (j) {
          drafts[c.id] = ''; text.value = ''; t.items.push(j.item); fill(body, t); body.scrollTop = body.scrollHeight;
          reply(c, t);
        }).catch(function (e) { if (window.ClassyarUI) window.ClassyarUI.toast(e.message || 'ارسال نشد.', 'error'); })
          .then(function () { send.disabled = false; text.focus(); });
      };
      text.addEventListener('input', function () { drafts[c.id] = text.value; });
      text.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); go(); } });
      send.addEventListener('click', go);
      form.appendChild(text); form.appendChild(send); detail.appendChild(form);
    }
    body.scrollTop = body.scrollHeight;
  }
  function fill(body, t) {
    body.textContent = '';
    t.items.slice(-30).forEach(function (m) {
      var el = node('div', '', 'cy-msg-bubble' + (m.mine ? ' is-mine' : ''));
      el.appendChild(node('p', m.body));
      el.appendChild(node('small', m.time + (m.mine ? (m.read ? ' · خوانده شد' : ' · ارسال شد') : '')));
      body.appendChild(el);
    });
    if (!t.items.length) body.appendChild(node('div', 'گفتگو را شروع کنید.', 'cy-msg-empty'));
  }
  /* فقط پاسخ دادن پیام‌ها را خوانده‌شده می‌کند؛ پیش‌نمایش با hover رسید خواندن نمی‌فرستد. */
  function reply(c, t) {
    var last = t.items.reduce(function (a, m) { return m.mine ? a : Math.max(a, m.id); }, 0);
    var job = last && c.unread ? request(base + '/read', { with: c.id, upto: last }).then(function (j) {
      document.querySelectorAll('[data-msg-count]').forEach(function (el) { el.hidden = !j.unread; el.textContent = fa(j.unread); });
    }) : Promise.resolve();
    job.catch(function () {}).then(function () { refresh(true); });
  }

  var hover = function (e) { return e.pointerType === 'mouse'; };
  [tab, dock].forEach(function (el) {
    el.addEventListener('pointerenter', function (e) { if (!hover(e)) return; clearTimeout(outTimer); if (dock.hidden) inTimer = setTimeout(function () { setOpen(true); }, 120); });
    el.addEventListener('pointerleave', function (e) { if (!hover(e)) return; clearTimeout(inTimer); outTimer = setTimeout(function () { if (!pinned && !busy()) setOpen(false); }, 400); });
  });
  tab.addEventListener('pointerenter', function () { loadList(false).catch(function () {}); });
  tab.addEventListener('click', function () { if (dock.hidden || !pinned) { setOpen(true); pinned = true; } else setOpen(false); });
  find.addEventListener('input', render);
  close.addEventListener('click', function () { setOpen(false); });
  /* دکمهٔ نوار بالا همین پنل را باز می‌کند (لینک صفحهٔ پیام‌ها پشتیبان بدون JS است). */
  var opener = document.querySelector('.cy-topbar [data-msg-open]');
  if (opener) opener.addEventListener('click', function (e) {
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
    e.preventDefault();
    api.toggle();
  });
  document.addEventListener('pointerdown', function (e) { if (!dock.hidden && !dock.contains(e.target) && !tab.contains(e.target) && !(opener && opener.contains(e.target))) setOpen(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !dock.hidden) { var had = dock.contains(document.activeElement); setOpen(false); if (had) tab.focus(); } });
  document.addEventListener('cy:messages', function () {
    listAt = 0; threads = {};
    if (dock.hidden) return;
    refresh(true);
    var id = shown;
    if (id) loadThread(id).then(function (t) { var b = detail.querySelector('.cy-dock-body'); if (b && shown === id) { fill(b, t); b.scrollTop = b.scrollHeight; } }).catch(function () {});
  });
  api.toggle = function () {
    if (dock.hidden) { setOpen(true); pinned = true; if (!window.matchMedia || matchMedia('(min-width:1024px)').matches) find.focus(); } else setOpen(false);
  };
})();
