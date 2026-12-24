/* پیام‌ها: فهرست گفتگو، تاریخچه، ارسال و دریافت لحظه‌ای. متن‌ها فقط با textContent درج می‌شوند. */
(function () {
  'use strict';
  var CY = window.CY || {};
  var root = document.querySelector('[data-messages]');
  if (!root || !CY.user) return;
  var base = CY.base + '/messages';
  var q = function (s) { return root.querySelector(s); };
  var convs = q('[data-msg-convs]'), body = q('[data-msg-body]'), name = q('[data-msg-name]');
  var compose = q('[data-msg-compose]'), text = q('[data-msg-text]'), sendBtn = q('[data-msg-send]');
  var cur = 0, seen = {}, synced = 0, oldest = 0, ready = false, timer, stopped = false, polling = false, delay = 0, sending = false, readSent = 0;
  var drafts = {};

  function request(url, data) {
    var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, sent;
    if (data) {
      var b = new URLSearchParams(); b.append(CY.csrf.field, CY.csrf.token);
      Object.keys(data).forEach(function (k) { b.append(k, data[k]); });
      sent = fetch(url, { method: 'POST', credentials: 'same-origin', headers: headers, body: b });
    } else {
      sent = fetch(url, { credentials: 'same-origin', headers: headers });
    }
    return sent.then(function (r) {
      if (r.status === 401 || r.status === 419) stopped = true;
      return r.json().then(function (j) { if (!j.success) throw new Error(j.msg); return j; });
    });
  }
  function fail(e) { if (window.ClassyarUI) window.ClassyarUI.toast((e && e.message) || 'ارتباط برقرار نشد.', 'error'); }
  function node(tag, txt, cls) { var e = document.createElement(tag); if (txt) e.textContent = txt; if (cls) e.className = cls; return e; }

  function loadConvs() {
    return request(base + '/conversations').then(function (j) {
      convs.textContent = '';
      j.items.forEach(function (c) {
        var b = node('button', '', 'cy-msg-conv' + (c.id === cur ? ' is-active' : '')); b.type = 'button'; b.title = c.time;
        var head = node('b'); head.appendChild(node('span', c.name));
        if (c.unread && c.id !== cur) head.appendChild(node('i', Number(c.unread).toLocaleString('fa-IR')));
        b.appendChild(head); b.appendChild(node('span', c.preview));
        b.addEventListener('click', function () { open(c.id); });
        convs.appendChild(b);
      });
      if (!j.items.length) convs.appendChild(node('div', 'هنوز گفتگویی ندارید.', 'cy-msg-empty'));
    }).catch(fail);
  }

  function bubble(m) {
    var el = node('div', '', 'cy-msg-bubble' + (m.mine ? ' is-mine' : ''));
    el.setAttribute('data-id', m.id);
    el.appendChild(node('p', m.body));
    var meta = node('small', m.time);
    if (m.mine) meta.appendChild(node('span', m.read ? ' · خوانده شد' : ' · ارسال شد', 'cy-msg-state'));
    el.appendChild(meta);
    return el;
  }

  /* درج مرتب بر اساس id و بدون تکرار */
  function add(items) {
    var stick = body.scrollHeight - body.scrollTop - body.clientHeight < 80;
    items.forEach(function (m) {
      if (seen[m.id]) return;
      seen[m.id] = true;
      var empty = body.querySelector('.cy-msg-empty'); if (empty) empty.remove();
      var next = Array.prototype.find.call(body.querySelectorAll('.cy-msg-bubble'), function (e) { return +e.getAttribute('data-id') > m.id; });
      body.insertBefore(bubble(m), next || null);
    });
    if (stick) body.scrollTop = body.scrollHeight;
  }

  function markRead() {
    var last = 0;
    Array.prototype.forEach.call(body.querySelectorAll('.cy-msg-bubble:not(.is-mine)'), function (e) { last = Math.max(last, +e.getAttribute('data-id')); });
    if (!cur || document.hidden || last <= readSent) return;
    var who = cur; readSent = last;
    request(base + '/read', { with: who, upto: last }).then(function (j) {
      document.querySelectorAll('[data-msg-count]').forEach(function (el) { el.hidden = !j.unread; el.textContent = j.unread > 99 ? '۹۹+' : Number(j.unread).toLocaleString('fa-IR'); });
      loadConvs();
    }).catch(function () { if (cur === who) readSent = 0; });
  }

  function moreButton() {
    var b = node('button', 'پیام‌های قدیمی‌تر', 'cy-btn cy-btn-ghost cy-msg-more'); b.type = 'button';
    b.addEventListener('click', function () {
      var who = cur; b.disabled = true;
      request(base + '/thread?with=' + who + '&before=' + oldest).then(function (j) {
        if (who !== cur) return;
        var h = body.scrollHeight;
        b.remove(); add(j.items);
        if (j.items.length) oldest = j.items[0].id;
        if (j.more) body.insertBefore(moreButton(), body.firstChild);
        body.scrollTop += body.scrollHeight - h;
        markRead();
      }).catch(function (e) { b.disabled = false; fail(e); });
    });
    return b;
  }

  function open(id) {
    if (cur) drafts[cur] = text.value;
    cur = id; seen = {}; synced = 0; oldest = 0; ready = false; readSent = 0;
    clearTimeout(timer);
    root.classList.add('is-open'); body.textContent = ''; name.textContent = '…'; compose.hidden = true;
    text.value = drafts[id] || '';
    history.replaceState(null, '', base + '?with=' + id);
    request(base + '/thread?with=' + id).then(function (j) {
      if (id !== cur) return;
      name.textContent = j.name; compose.hidden = !j.canSend;
      body.textContent = '';
      if (!j.items.length) body.appendChild(node('div', 'گفتگو را شروع کنید.', 'cy-msg-empty'));
      add(j.items);
      if (j.items.length) { oldest = j.items[0].id; synced = j.items[j.items.length - 1].id; }
      if (j.more) body.insertBefore(moreButton(), body.firstChild);
      body.scrollTop = body.scrollHeight;
      ready = true; markRead(); loadConvs(); schedule();
    }).catch(function (e) { if (id === cur) { name.textContent = 'گفتگو باز نشد'; fail(e); } });
  }

  function schedule() {
    clearTimeout(timer);
    if (!stopped && ready && !document.hidden) timer = setTimeout(poll, delay || 4000);
  }

  function poll() {
    if (!ready || polling || stopped) return;
    var who = cur; polling = true;
    request(base + '/poll?with=' + who + '&after=' + synced).then(function (j) {
      if (who !== cur) return;
      delay = 0;
      add(j.items);
      if (j.items.length) { synced = j.items[j.items.length - 1].id; loadConvs(); }
      Array.prototype.forEach.call(body.querySelectorAll('.cy-msg-bubble.is-mine'), function (e) {
        if (+e.getAttribute('data-id') <= j.readUpTo) e.querySelector('.cy-msg-state').textContent = ' · خوانده شد';
      });
      markRead();
    }).catch(function () { delay = Math.min(60000, (delay || 4000) * 2); })
      .then(function () { polling = false; schedule(); });
  }

  function send() {
    var v = text.value.trim(), who = cur;
    if (!v || !who || sending) return;
    sending = true; sendBtn.disabled = true;
    request(base + '/send', { to: who, body: v }).then(function (j) {
      drafts[who] = '';
      if (who === cur) { if (text.value.trim() === v) text.value = ''; add([j.item]); body.scrollTop = body.scrollHeight; }
      loadConvs();
    }).catch(fail).then(function () { sending = false; sendBtn.disabled = false; text.focus(); });
  }

  sendBtn.addEventListener('click', send);
  text.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); } });
  q('[data-msg-new]').addEventListener('change', function (e) {
    var m = /#(\d+)\s*$/.exec(e.target.value);
    if (m) { e.target.value = ''; open(+m[1]); }
  });
  q('[data-msg-back]').addEventListener('click', function () {
    drafts[cur] = text.value; cur = 0; ready = false; clearTimeout(timer);
    root.classList.remove('is-open'); history.replaceState(null, '', base); loadConvs();
  });
  document.addEventListener('visibilitychange', function () { if (document.hidden) clearTimeout(timer); else { markRead(); poll(); } });
  document.addEventListener('cy:messages', loadConvs);

  loadConvs();
  var start = +root.getAttribute('data-with');
  if (start) open(start);
})();
