/* Кабинет магазина — одностраничное приложение.
   Данные — admin/api.php; разделы и формы строятся по описанию, которое сервер отдаёт из конфига сайта. */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const app = $('#app');
  const S = { user: null, csrf: null, cfg: null, catalog: null, orders: null, dirty: false, newCount: 0 };

  /* ---------- помощники ---------- */
  function el(tag, props, ...kids) {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(props || {})) {
      if (v == null || v === false) continue;
      if (k === 'class') n.className = v;
      else if (k === 'html') n.innerHTML = v;
      else if (k === 'style') n.style.cssText = v;
      else if (k === 'dataset') Object.assign(n.dataset, v);
      else if (k.startsWith('on') && typeof v === 'function') n.addEventListener(k.slice(2), v);
      else if ((k === 'value' || k === 'checked' || k === 'disabled' || k === 'selected') && k in n) n[k] = v;
      else n.setAttribute(k, v === true ? '' : v);
    }
    for (const c of kids.flat(Infinity)) if (c != null && c !== false) n.append(c instanceof Node ? c : document.createTextNode(String(c)));
    return n;
  }
  const rub = n => (n == null || n === '' ? '—' : Math.round(Number(n)).toLocaleString('ru-RU') + ' ₽');
  const when = iso => new Date(iso).toLocaleString('ru-RU', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  const day = iso => new Date(iso).toLocaleDateString('ru-RU', { day: 'numeric', month: 'long', year: 'numeric' });
  const clone = o => JSON.parse(JSON.stringify(o));
  const plural = (n, a, b, c) => { const m = n % 10, h = n % 100; return m === 1 && h !== 11 ? a : m >= 2 && m <= 4 && (h < 12 || h > 14) ? b : c; };
  const clean = s => String(s ?? '').replace(/⁠/g, '').replace(/ /g, ' ');
  const put = (node, ...kids) => node.replaceChildren(...kids.flat(Infinity).filter(k => k != null && k !== false));

  let toastT;
  function toast(msg, err = false) {
    let t = $('.toast');
    if (!t) { t = el('div', { class: 'toast', role: 'status' }); document.body.append(t); }
    t.textContent = msg;
    t.classList.toggle('is-err', err);
    t.classList.add('is-on');
    clearTimeout(toastT);
    toastT = setTimeout(() => t.classList.remove('is-on'), err ? 5000 : 2600);
  }

  async function api(a, opts = {}) {
    const q = opts.query ? '&' + new URLSearchParams(opts.query) : '';
    const init = { method: opts.body || opts.form ? 'POST' : 'GET', headers: {}, credentials: 'same-origin' };
    if (init.method === 'POST') init.headers['X-CSRF-Token'] = S.csrf || '';
    if (opts.form) init.body = opts.form;
    else if (opts.body) { init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(opts.body); }
    let r;
    try { r = await fetch('api.php?a=' + a + q, init); } catch (e) { throw new Error('Нет связи с сервером. Проверьте интернет'); }
    let d = {};
    try { d = await r.json(); } catch (e) { throw new Error('Сервер ответил непонятно (' + r.status + ')'); }
    if (r.status === 401 && a !== 'login') { S.user = null; render(); throw new Error('Войдите заново'); }
    if (r.status === 419) { await boot(true); throw new Error('Сессия обновилась — повторите действие'); }
    if (!d.ok) throw new Error(d.error || 'Не получилось');
    return d;
  }

  const ICONS = {
    orders: '<path d="M5.5 8h13l-1 12.5h-11L5.5 8Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
    products: '<path d="M3.5 12.5 11 5h7.5v7.5L11 20z"/><circle cx="15" cy="9" r="1.4"/>',
    cats: '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
    promos: '<path d="M18.5 5.5 5.5 18.5"/><circle cx="7.5" cy="7.5" r="2.3"/><circle cx="16.5" cy="16.5" r="2.3"/>',
    settings: '<circle cx="12" cy="12" r="3"/><path d="M12 3v2.5M12 18.5V21M3 12h2.5M18.5 12H21M5.6 5.6l1.8 1.8M16.6 16.6l1.8 1.8M5.6 18.4l1.8-1.8M16.6 7.4l1.8-1.8"/>',
    users: '<circle cx="9" cy="8.5" r="3.2"/><path d="M3.5 19.5c.6-3.2 2.8-5 5.5-5s4.9 1.8 5.5 5"/><circle cx="17" cy="9.5" r="2.4"/><path d="M15.8 14.6c2.3.2 3.9 1.7 4.4 4.4"/>',
    menu: '<path d="M4 7h16M4 12h16M4 17h16"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    ext: '<path d="M14 5h5v5M19 5l-8 8M18 14v5H5V6h5"/>',
    down: '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
  };
  const icon = n => { const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor'); s.setAttribute('stroke-width', '1.7'); s.setAttribute('stroke-linecap', 'round'); s.setAttribute('stroke-linejoin', 'round'); s.setAttribute('aria-hidden', 'true'); s.innerHTML = ICONS[n] || ''; return s; };

  const NAV = { orders: 'Заказы', products: 'Товары', cats: 'Разделы', promos: 'Акции', settings: 'Настройки', users: 'Доступы' };
  const can = m => S.cfg && S.cfg.modules.includes(m);
  const label = (k, d) => (S.cfg.labels && S.cfg.labels[k]) || d;

  // картинка сайта по шаблону из конфига: {base}-s.jpg и т. п.; кабинет лежит в /admin/, сайт — уровнем выше
  function asset(kind, value, full = false) {
    if (!value) return '';
    const k = S.cfg.images[kind] || { thumb: '{base}', full: '{base}' };
    return '../' + (full ? k.full : k.thumb).replace('{base}', value);
  }
  function pathGet(o, path) { return (path || []).reduce((x, k) => (x == null ? x : x[k]), o); }
  function productThumb(p) { return asset('photo', pathGet(p, S.cfg.product.thumb || ['photos', 0])); }
  const P = () => S.cfg.product;
  const pk = (key, def) => P()[key] || def;

  async function loadCatalog(force) {
    if (!S.catalog || force) S.catalog = (await api('catalog')).catalog;
    return S.catalog;
  }

  /* ---------- запуск и вход ---------- */
  async function boot(quiet) {
    try {
      const d = await fetch('api.php?a=me', { credentials: 'same-origin' }).then(r => r.json());
      S.user = d.user; S.csrf = d.csrf; S.cfg = d.config; S.needsSetup = d.needsSetup;
    } catch (e) { app.textContent = 'Не удалось связаться с сервером.'; return; }
    if (goNext()) return;
    if (!quiet) render();
  }
  /* «есть привезём»: со страницы заказов приходят на вход с ?next=zayavki — после входа владельца возвращаем туда */
  function goNext() {
    if (!S.user || S.user.role !== 'owner' || new URLSearchParams(location.search).get('next') !== 'zayavki') return false;
    location.replace('../zayavki/');
    return true;
  }

  function viewLogin() {
    const setup = S.needsSetup;
    const err = el('p', { class: 'err', hidden: true });
    const f = el('form', { class: 'login__box', onsubmit: async e => {
      e.preventDefault();
      const fd = new FormData(f);
      const b = Object.fromEntries(fd.entries());
      if (setup && b.password !== b.password2) { err.textContent = 'Пароли не совпадают'; err.hidden = false; return; }
      $('button', f).disabled = true;
      try {
        const d = await api(setup ? 'setup' : 'login', { body: b });
        S.user = d.user; S.csrf = d.csrf; S.cfg = d.config; S.needsSetup = false;
        if (goNext()) return;
        if (!location.hash || location.hash === '#/') location.hash = '#/' + S.cfg.modules[0];
        render();
      } catch (ex) { err.textContent = ex.message; err.hidden = false; $('button', f).disabled = false; }
    } },
      el('p', { class: 'login__brand' }, S.cfg ? S.cfg.name : 'Магазин'),
      el('h1', {}, setup ? 'Создайте вход владельца' : 'Вход в кабинет'),
      setup ? el('label', { class: 'field' }, el('span', {}, 'Ваше имя'), el('input', { class: 'input', name: 'name', required: true, autocomplete: 'name' })) : null,
      el('label', { class: 'field' }, el('span', {}, 'Логин'), el('input', { class: 'input', name: 'login', required: true, autocomplete: 'username', autocapitalize: 'none', spellcheck: 'false', pattern: setup ? '[A-Za-z0-9._-]{3,32}' : null, title: setup ? 'Латинские буквы, цифры, точка, дефис' : null })),
      el('label', { class: 'field' }, el('span', {}, 'Пароль'), el('input', { class: 'input', name: 'password', type: 'password', required: true, minlength: setup ? 8 : null, autocomplete: setup ? 'new-password' : 'current-password' })),
      setup ? el('label', { class: 'field' }, el('span', {}, 'Пароль ещё раз'), el('input', { class: 'input', name: 'password2', type: 'password', required: true, autocomplete: 'new-password' })) : null,
      setup && !['localhost', '127.0.0.1'].includes(location.hostname) ? el('label', { class: 'field' }, el('span', {}, 'Код первого входа'), el('input', { class: 'input', name: 'code', required: true, autocomplete: 'off' })) : null,
      err,
      el('button', { class: 'btn', type: 'submit' }, setup ? 'Создать и войти' : 'Войти'),
      el('p', { class: 'login__note' }, setup ? 'Логин — латиницей, пароль — от 8 символов. Менеджеров добавите потом в разделе «Доступы».' : 'Забыли пароль — попросите владельца сменить его в разделе «Доступы».'));
    put(app, el('div', { class: 'login' }, f));
    $('input', f).focus();
  }

  /* ---------- каркас ---------- */
  function shell(active) {
    const nav = el('nav', { class: 'nav' }, S.cfg.modules.map(m => el('a', { href: '#/' + m, class: m === active ? 'is-on' : null },
      icon(m), NAV[m] || m, m === 'orders' && S.newCount ? el('span', { class: 'count' }, S.newCount) : null)));
    if (S.cfg.ordersLink) nav.prepend(el('a', { href: S.cfg.ordersLink, target: '_blank', rel: 'noopener' }, icon('orders'), 'Заказы ↗'));
    const side = el('aside', { class: 'side' },
      el('div', { class: 'side__brand' }, el('b', {}, S.cfg.name), el('span', {}, 'кабинет магазина')),
      nav,
      el('div', { class: 'side__foot' }, el('b', {}, S.user.name), el('span', {}, S.user.roleName),
        el('div', { class: 'links' },
          el('a', { href: S.cfg.siteUrl || '../', target: '_blank', rel: 'noopener' }, 'Открыть сайт'),
          el('a', { href: '#/account' }, 'Пароль'),
          el('button', { type: 'button', onclick: async () => { await api('logout', { body: {} }).catch(() => {}); S.user = null; S.catalog = null; render(); } }, 'Выйти'))));
    const main = el('main', { class: 'main' });
    const shellEl = el('div', { class: 'shell' },
      el('div', { class: 'mob' }, el('button', { type: 'button', 'aria-label': 'Меню', onclick: () => shellEl.classList.add('is-menu') }, icon('menu')), el('b', {}, S.cfg.name)),
      side, main);
    side.addEventListener('click', e => { if (e.target.closest('a')) shellEl.classList.remove('is-menu'); });
    shellEl.addEventListener('click', e => { if (e.target === shellEl && shellEl.classList.contains('is-menu')) shellEl.classList.remove('is-menu'); });
    const scrim = el('div', { class: 'scrim', hidden: true, onclick: () => shellEl.classList.remove('is-menu') });
    new MutationObserver(() => { scrim.hidden = !shellEl.classList.contains('is-menu'); }).observe(shellEl, { attributes: true, attributeFilter: ['class'] });
    put(app, shellEl, scrim);
    return main;
  }
  function top(main, title, crumb, ...actions) {
    main.append(el('div', { class: 'top' },
      el('div', {}, crumb ? el('a', { class: 'crumb', href: crumb[1] }, '← ', crumb[0]) : null, el('h1', {}, title)),
      actions.length ? el('div', { class: 'top__act' }, actions) : null));
  }
  function loading(main) { const p = el('p', { class: 'muted' }, 'Загружаю…'); main.append(p); return p; }

  /* ---------- маршруты ---------- */
  const routes = [
    [/^#\/orders\/([A-Z]{1,4}-\d+)$/, m => viewOrder(m[1])],
    [/^#\/orders$/, () => viewOrders()],
    [/^#\/products\/new$/, () => viewProduct(null)],
    [/^#\/products\/(.+)$/, m => viewProduct(decodeURIComponent(m[1]))],
    [/^#\/products$/, () => viewProducts()],
    [/^#\/cats$/, () => viewCats()],
    [/^#\/promos$/, () => viewPromos()],
    [/^#\/settings$/, () => viewSettings()],
    [/^#\/users$/, () => viewUsers()],
    [/^#\/account$/, () => viewAccount()],
  ];
  let lastHash = location.hash;
  function render() {
    app.className = '';
    if (!S.user) return viewLogin();
    const h = location.hash;
    for (const [re, fn] of routes) {
      const m = h.match(re);
      if (m) { const mod = h.split('/')[1]; if (NAV[mod] && !can(mod)) break; return fn(m); }
    }
    location.replace('#/' + S.cfg.modules[0]);
  }
  window.addEventListener('hashchange', () => {
    if (S.dirty && !confirm('Есть несохранённые изменения. Уйти без сохранения?')) { history.replaceState(null, '', lastHash); return; }
    S.dirty = false;
    lastHash = location.hash;
    window.scrollTo(0, 0);
    render();
  });
  window.addEventListener('beforeunload', e => { if (S.dirty) { e.preventDefault(); e.returnValue = ''; } });

  // счётчик новых заказов в меню — раз в минуту
  async function refreshNew() {
    if (!S.user || !can('orders')) return;
    try {
      const d = await api('orders.list', { query: { status: 'new' } });
      const n = d.orders.length;
      if (n !== S.newCount) {
        if (n > S.newCount && S.newCount !== 0) toast('Новый заказ на сайте');
        S.newCount = n;
        const a = $('.nav a[href="#/orders"]');
        if (a) { $('.count', a)?.remove(); if (n) a.append(el('span', { class: 'count' }, n)); }
      }
    } catch (e) {}
  }
  setInterval(refreshNew, 60000);

  /* ================= заказы ================= */
  const stName = id => (S.cfg.statuses.find(s => s[0] === id) || [id, id])[1];
  const chip = st => el('span', { class: 'chip chip--' + st }, stName(st));

  async function viewOrders() {
    const main = shell('orders');
    top(main, 'Заказы', null, el('a', { class: 'btn btn--line btn--sm', href: 'api.php?a=orders.csv' }, icon('down'), 'Скачать в Excel'));
    const ld = loading(main);
    let list;
    try { list = (await api('orders.list')).orders; } catch (e) { ld.textContent = e.message; return; }
    ld.remove();
    S.newCount = list.filter(o => o.status === 'new').length;
    let st = sessionStorage.getItem('ordSt') || '', q = '';
    const tabs = el('div', { class: 'tabs', role: 'tablist' });
    const search = el('input', { class: 'input search', type: 'search', placeholder: 'Номер, имя или телефон', oninput: () => { q = search.value.trim().toLowerCase(); paint(); } });
    const box = el('div');
    main.append(el('div', { class: 'toolbar' }, search), tabs, box);
    function paint() {
      put(tabs, ...[['', 'Все']].concat(S.cfg.statuses).map(([id, name]) => {
        const n = id ? list.filter(o => o.status === id).length : list.length;
        return el('button', { class: 'tab' + (st === id ? ' is-on' : ''), type: 'button', onclick: () => { st = id; sessionStorage.setItem('ordSt', st); paint(); } }, name, el('b', {}, n));
      }));
      const digits = q.replace(/\D/g, '');
      const rows = list.filter(o => (!st || o.status === st) && (!q || (o.num + ' ' + o.name).toLowerCase().includes(q) || (digits.length >= 3 && String(o.phone).replace(/\D/g, '').includes(digits))));
      if (!list.length) { put(box, el('div', { class: 'empty card' }, el('b', {}, 'Заказов пока нет'), 'Как только покупатель оформит заказ на сайте, он появится здесь, а вам придёт уведомление.')); return; }
      if (!rows.length) { put(box, el('div', { class: 'empty' }, 'Ничего не нашлось')); return; }
      put(box, el('table', { class: 'table' },
        el('thead', {}, el('tr', {}, el('th', {}, 'Заказ'), el('th', {}, 'Покупатель'), el('th', {}, 'Вещей'), el('th', { class: 'r' }, 'Сумма'), el('th', {}, 'Статус'))),
        el('tbody', {}, rows.map(o => el('tr', { onclick: () => { location.hash = '#/orders/' + o.num; } },
          el('td', {}, el('span', { class: 'num' }, o.num), el('div', { class: 'sm' }, when(o.created))),
          el('td', {}, o.name || '—', el('div', { class: 'sm' }, o.phone || '')),
          el('td', {}, o.count),
          el('td', { class: 'r num' }, rub(o.total)),
          el('td', {}, chip(o.status)))))));
    }
    paint();
  }

  function tgLink(handle) {
    const h = String(handle || '').trim();
    const d = h.replace(/\D/g, '');
    if (/^@?[A-Za-z][A-Za-z0-9_]{3,}$/.test(h)) return 'https://t.me/' + h.replace(/^@/, '');
    if (d.length >= 10) return 'https://t.me/+' + (d.length === 11 && d[0] === '8' ? '7' + d.slice(1) : d);
    return null;
  }

  async function viewOrder(num) {
    const main = shell('orders');
    top(main, 'Заказ ' + num, ['Все заказы', '#/orders']);
    const ld = loading(main);
    let o;
    try { o = (await api('orders.get', { query: { num } })).order; if (can('products')) await loadCatalog().catch(() => null); } catch (e) { ld.textContent = e.message; return; }
    ld.remove();
    $('.top h1', main).after(el('div', { class: 'muted', style: 'margin-top:4px' }, 'Оформлен ' + when(o.created)));
    const byId = {};
    (S.catalog?.products || []).forEach(p => { byId[p.id] = p; });
    const f = o.fields || {};
    const labelOf = k => (S.cfg.orderFields.find(x => x.key === k) || {}).label || k;
    const optName = (k, v) => { const fd = S.cfg.orderFields.find(x => x.key === k); const op = fd && fd.options && fd.options.find(x => x[0] === v); return op ? op[1] : v; };

    // состав
    const items = el('div', { class: 'items' }, o.items.map(it => {
      const p = byId[it.id];
      const v = p && p.variants ? p.variants[it.v] || p.variants[0] : p;
      const img = v ? asset('photo', (v.photos || [])[0]) : '';
      return el('div', { class: 'item' },
        img ? el('img', { class: 'thumb', src: img, alt: '' }) : el('div', { class: 'thumb' }),
        el('div', {}, p ? el('a', { href: '#/products/' + encodeURIComponent(p.id), style: 'font-weight:600;text-decoration:none' }, it.name) : el('b', {}, it.name),
          el('small', {}, [it.color, it.size ? 'размер ' + it.size : null, it.qty > 1 ? it.qty + ' шт. × ' + rub(it.price) : null].filter(Boolean).join(' · '))),
        el('b', {}, rub(it.sum)));
    }));
    const t = o.totals;
    const sums = el('div', { class: 'sums' },
      el('div', {}, el('span', {}, 'Товары'), el('span', {}, rub(t.sub))),
      (t.discounts || []).map(d => el('div', { class: 'disc' }, el('span', {}, d[0]), el('span', {}, '−' + rub(d[1])))),
      (t.extras || []).map(x => el('div', { class: 'gift' }, el('span', {}, '+ ' + x), el('span', {}, '0 ₽'))),
      el('div', { class: 'total' }, el('span', {}, 'Итого'), el('span', {}, rub(t.total))));

    // покупатель
    const kv = el('dl', { class: 'kv' });
    S.cfg.orderFields.forEach(fd => {
      const v = f[fd.key];
      if (v === null || v === undefined || v === '' || fd.type === 'bool') return;
      kv.append(el('dt', {}, fd.label), el('dd', {}, optName(fd.key, v)));
    });
    const consents = S.cfg.orderFields.filter(fd => fd.type === 'bool').map(fd => (f[fd.key] ? '✓ ' : '✗ ') + fd.label);
    if (consents.length) kv.append(el('dt', {}, 'Согласия'), el('dd', { class: 'muted' }, consents.join(' · ')));
    if (o.promoTyped) kv.append(el('dt', {}, 'Промокод'), el('dd', {}, o.promoTyped, o.promo ? '' : ' — не сработал'));
    const btns = el('div', { class: 'contact-btns' });
    const tg = f.messenger === 'telegram' || /telegram/i.test(f.messenger || '') ? tgLink(f.handle || f.tg) : null;
    if (tg) btns.append(el('a', { class: 'btn btn--sm', href: tg, target: '_blank', rel: 'noopener' }, 'Написать в Telegram'));
    if (f.phone) btns.append(el('a', { class: 'btn btn--line btn--sm', href: 'tel:' + String(f.phone).replace(/[^\d+]/g, '') }, 'Позвонить'));
    if (f.email) btns.append(el('a', { class: 'btn btn--line btn--sm', href: 'mailto:' + f.email + '?subject=' + encodeURIComponent('Заказ ' + o.num) }, 'Написать на почту'));
    if (f.messenger === 'max') btns.append(el('span', { class: 'hint', style: 'align-self:center' }, 'MAX: найдите покупателя по номеру ' + (f.handle || f.phone || '')));

    // статус, трек, заметки
    let cur = o.status;
    const stBox = el('div', { class: 'statuses' });
    const paintSt = () => put(stBox, ...S.cfg.statuses.map(([id, name]) => el('button', { type: 'button', class: id === cur ? 'is-on' : null, onclick: () => save({ status: id }) }, name)));
    paintSt();
    const track = el('input', { class: 'input', value: o.track || '', placeholder: 'Например, 10123456789' });
    const note = el('textarea', { class: 'textarea', rows: 3, placeholder: 'Для себя: о чём договорились, что уточнить' });
    const notes = el('ul', { class: 'log' });
    const hist = el('ul', { class: 'log' });
    function paintLogs() {
      put(notes, ...(o.notes || []).slice().reverse().map(n => el('li', {}, el('time', {}, when(n.at) + ' · ' + n.by), n.text)));
      put(hist, ...(o.history || []).slice().reverse().map(h => el('li', {}, el('time', {}, when(h.at) + ' · ' + h.by), stName(h.status))));
    }
    paintLogs();
    async function save(patch) {
      try {
        o = (await api('orders.update', { body: Object.assign({ num }, patch) })).order;
        cur = o.status; paintSt(); paintLogs();
        if (patch.note) note.value = '';
        toast('Сохранено');
        refreshNew();
      } catch (e) { toast(e.message, true); }
    }
    main.append(el('div', { class: 'cols' },
      el('div', {},
        el('section', { class: 'card' }, el('h2', {}, 'Состав', el('small', {}, o.items.reduce((s, i) => s + i.qty, 0) + ' шт.')), items, sums),
        el('section', { class: 'card' }, el('h2', {}, 'Покупатель'), kv, btns),
        el('section', { class: 'card' }, el('h2', {}, 'Заметки'), el('div', { class: 'stack' }, note,
          el('div', {}, el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => note.value.trim() && save({ note: note.value }) }, 'Добавить заметку')), notes))),
      el('aside', {},
        el('section', { class: 'card' }, el('h2', {}, 'Статус'), stBox),
        el('section', { class: 'card' }, el('h2', {}, 'Трек-номер'), el('div', { class: 'stack' }, track,
          el('div', {}, el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => save({ track: track.value }) }, 'Сохранить трек')))),
        el('section', { class: 'card' }, el('h2', {}, 'История'), hist))));
  }

  /* ================= товары: список ================= */
  async function viewProducts() {
    const main = shell('products');
    top(main, 'Товары', null, el('a', { class: 'btn btn--sm', href: '#/products/new' }, icon('plus'), 'Добавить товар'));
    const ld = loading(main);
    try { await loadCatalog(true); } catch (e) { ld.textContent = e.message; return; }
    ld.remove();
    const C = S.catalog;
    const catKey = pk('catKey', 'cat'), priceKey = pk('priceKey', 'price'), oldKey = pk('oldPriceKey', 'old'), newKey = pk('newKey', 'isNew'), title = pk('title', 'name');
    const catName = id => (C.cats.find(c => c.id === id) || {}).name || '—';
    const lineKey = pk('lineKey', 'line');
    let q = '', cat = sessionStorage.getItem('prCat') || '', line = sessionStorage.getItem('prLine') || '', flag = sessionStorage.getItem('prFlag') || '';
    const sel = new Set();
    const search = el('input', { class: 'input search', type: 'search', placeholder: 'Поиск по названию', oninput: () => { q = search.value.trim().toLowerCase(); paint(); } });
    const catSel = el('select', { class: 'select', onchange: () => { cat = catSel.value; sessionStorage.setItem('prCat', cat); paint(); } },
      el('option', { value: '' }, 'Все разделы'), C.cats.map(c => el('option', { value: c.id, selected: c.id === cat }, c.name)));
    const lineSel = (C.lines || []).length ? el('select', { class: 'select', onchange: () => { line = lineSel.value; sessionStorage.setItem('prLine', line); paint(); } },
      el('option', { value: '' }, 'Все ' + label('lines', 'Линейки').toLowerCase()), C.lines.map(c => el('option', { value: c.id, selected: c.id === line }, c.name))) : null;
    const flagSel = el('select', { class: 'select', onchange: () => { flag = flagSel.value; sessionStorage.setItem('prFlag', flag); paint(); } },
      [['', 'Все товары'], ['shown', 'На сайте'], ['hidden', 'Скрытые'], ['sold', 'Нет в наличии'], S.cfg.hasOld ? ['sale', 'Со скидкой'] : null, ['new', S.cfg.newLabel === 'Новинка' ? 'Новинки' : S.cfg.newLabel]].filter(Boolean).map(([v, n]) => el('option', { value: v, selected: v === flag }, n)));
    const box = el('div');
    const bulk = el('div', { class: 'bulk', hidden: true });
    main.append(el('div', { class: 'toolbar' }, search, catSel, lineSel, flagSel), box, bulk);
    const visible = p => (!q || clean(p[title]).toLowerCase().includes(q)) && (!cat || p[catKey] === cat) && (!line || p[lineKey] === line) &&
      (!flag || (flag === 'hidden' ? p.hidden : flag === 'shown' ? !p.hidden : flag === 'sold' ? !!p.soldOut : flag === 'sale' ? !!p[oldKey] : flag === 'new' ? !!p[newKey] : true));
    function paint() {
      const rows = C.products.filter(visible);
      const canDrag = !q && !cat && !line && !flag;
      if (!C.products.length) { put(box, el('div', { class: 'empty card' }, el('b', {}, 'Товаров пока нет'), 'Нажмите «Добавить товар».')); return; }
      if (!rows.length) { put(box, el('div', { class: 'empty' }, 'Ничего не нашлось')); paintBulk(); return; }
      const all = el('input', { type: 'checkbox', 'aria-label': 'Выбрать все', checked: rows.every(p => sel.has(p.id)), onchange: () => { rows.forEach(p => all.checked ? sel.add(p.id) : sel.delete(p.id)); paint(); } });
      const tbody = el('tbody');
      rows.forEach(p => {
        const cb = el('input', { type: 'checkbox', checked: sel.has(p.id), onclick: e => e.stopPropagation(), onchange: () => { cb.checked ? sel.add(p.id) : sel.delete(p.id); paintBulk(); all.checked = rows.every(x => sel.has(x.id)); } });
        const tags = el('div', { class: 'tags' },
          p.hidden ? el('span', { class: 'tag tag--hidden' }, 'Скрыт') : null,
          p[newKey] ? el('span', { class: 'tag tag--new' }, S.cfg.newLabel) : null,
          p.soldOut ? el('span', { class: 'tag' }, 'Нет в наличии') : null,
          p[oldKey] ? el('span', { class: 'tag tag--sale' }, '−' + Math.round((1 - p[priceKey] / p[oldKey]) * 100) + '%') : null);
        const nVar = (p.variants || []).length;
        const tr = el('tr', { draggable: canDrag ? 'true' : null, dataset: { id: p.id }, onclick: () => { location.hash = '#/products/' + encodeURIComponent(p.id); } },
          el('td', { class: 'drag', title: canDrag ? 'Перетащите, чтобы поменять порядок на сайте' : 'Порядок меняется без фильтров и поиска' }, canDrag ? '⋮⋮' : ''),
          el('td', { class: 'cb-cell', onclick: e => e.stopPropagation() }, cb),
          el('td', {}, el('img', { class: 'thumb', src: productThumb(p), alt: '', loading: 'lazy' })),
          el('td', {}, el('div', { class: 'pname' }, clean(p[title]), el('small', {}, catName(p[catKey]) + (nVar > 1 ? ' · ' + nVar + ' ' + plural(nVar, 'цвет', 'цвета', 'цветов') : '')))),
          el('td', { class: 'r price' }, rub(p[priceKey]), p[oldKey] ? el('s', {}, rub(p[oldKey])) : null),
          el('td', {}, tags));
        tbody.append(tr);
      });
      put(box, el('table', { class: 'table' }, el('thead', {}, el('tr', {}, el('th', {}), el('th', { class: 'cb-cell' }, all), el('th', {}), el('th', {}, 'Товар'), el('th', { class: 'r' }, 'Цена'), el('th', {}))), tbody));
      if (canDrag) dragRows(tbody, 'tr', async ids => {
        const order = ids.concat(C.products.map(p => p.id).filter(id => !ids.includes(id)));
        C.products.sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id));
        try { await api('products.reorder', { body: { ids: order } }); toast('Порядок на сайте обновлён'); } catch (e) { toast(e.message, true); }
      });
      paintBulk();
    }
    function paintBulk() {
      bulk.hidden = !sel.size;
      if (!sel.size) return;
      const act = async (action, value) => {
        try { await api('products.bulk', { body: { ids: [...sel], action, value } }); await loadCatalog(true); Object.assign(C, S.catalog); sel.clear(); paint(); toast('Готово'); }
        catch (e) { toast(e.message, true); }
      };
      put(bulk, el('b', {}, 'Выбрано: ' + sel.size),
        el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => act('hide') }, 'Скрыть'),
        el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => act('show') }, 'Показать'),
        el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => act('new', true) }, S.cfg.newLabel),
        el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => act('new', false) }, S.cfg.newLabel === 'Новинка' ? 'Не новинка' : 'Убрать: ' + S.cfg.newLabel.toLowerCase()),
        !S.cfg.hasOld ? null : el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => { const v = prompt('Скидка в процентах: сейчас цена станет старой (зачёркнутой), новая — меньше на столько процентов', '20'); if (v && +v > 0) act('discount', +v); } }, 'Скидка %'),
        !S.cfg.hasOld ? null : el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => act('undiscount') }, 'Убрать скидку'),
        moveSel('cats', 'В раздел…'), moveSel('lines', 'В линейку…'),
        el('button', { class: 'btn btn--ghost btn--sm', type: 'button', style: 'color:#fff', onclick: () => { sel.clear(); paint(); } }, 'Снять выбор'));
      function moveSel(coll, text) {
        if (!(C[coll] || []).length) return null;
        const s = el('select', { class: 'select select--sm', onchange: () => { if (s.value) act(coll === 'cats' ? 'cat' : 'line', s.value === '-' ? '' : s.value); } },
          el('option', { value: '' }, text), C[coll].map(c => el('option', { value: c.id }, c.name)), coll === 'lines' ? el('option', { value: '-' }, 'Без линейки') : null);
        return s;
      }
    }
    paint();
  }

  // перетаскивание строк мышью (на телефоне порядок меняется стрелками в карточке товара не нужен — сайт и так сортирует)
  function dragRows(container, sel, done) {
    let dragEl = null;
    $$(sel, container).forEach(r => {
      if (r.getAttribute('draggable') !== 'true') return;
      r.addEventListener('dragstart', e => { dragEl = r; r.classList.add('is-drag'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); });
      r.addEventListener('dragend', () => { r.classList.remove('is-drag'); $$('.is-over', container).forEach(x => x.classList.remove('is-over')); });
      r.addEventListener('dragover', e => { if (!dragEl || dragEl === r) return; e.preventDefault(); $$('.is-over', container).forEach(x => x.classList.remove('is-over')); r.classList.add('is-over'); });
      r.addEventListener('drop', e => {
        e.preventDefault(); if (!dragEl || dragEl === r) return;
        const rows = $$(sel, container);
        if (rows.indexOf(dragEl) < rows.indexOf(r)) r.after(dragEl); else r.before(dragEl);
        done($$(sel, container).map(x => x.dataset.id));
      });
    });
  }

  /* ================= товар: редактор ================= */
  function blankProduct() {
    const p = {};
    P().fields.forEach(f => {
      if (f.type === 'bool') p[f.key] = false;
      else if (f.type === 'variants') p[f.key] = [blankVariant(f)];
      else if (f.type === 'pairs' || f.type === 'list' || f.type === 'photos') p[f.key] = [];
      else p[f.key] = null;
    });
    return p;
  }
  function blankVariant(f) {
    const v = {};
    f.fields.forEach(x => { v[x.key] = x.type === 'photos' ? [] : x.type === 'stock' ? {} : null; });
    return v;
  }

  async function viewProduct(id) {
    const main = shell('products');
    const ld = loading(main);
    try { await loadCatalog(); } catch (e) { ld.textContent = e.message; return; }
    ld.remove();
    const C = S.catalog;
    const orig = id ? C.products.find(p => p.id === id) : null;
    if (id && !orig) { top(main, 'Товар не найден', ['Все товары', '#/products']); return; }
    const p = orig ? clone(orig) : blankProduct();
    const title = pk('title', 'name');
    top(main, orig ? clean(orig[title]) : 'Новый товар', ['Все товары', '#/products']);
    const dirtyEl = el('span', { class: 'dirty', hidden: true }, 'Есть несохранённые изменения');
    const touch = () => { S.dirty = true; dirtyEl.hidden = false; paintPreview(); };

    // поля по группам — карточками
    const groups = [];
    P().fields.forEach(f => { const g = f.group || 'Основное'; let gr = groups.find(x => x.name === g); if (!gr) groups.push(gr = { name: g, fields: [] }); gr.fields.push(f); });
    const form = el('div');
    groups.forEach(g => {
      const card = el('section', { class: 'card' }, el('h2', {}, g.name));
      const body = el('div', { class: 'stack' });
      const inline = g.fields.filter(f => ['text', 'money', 'number', 'select'].includes(f.type));
      let row = null;
      g.fields.forEach(f => {
        const node = editor(f, p, touch, p);
        if (inline.includes(f) && inline.length > 1 && f.type !== 'text') {
          if (!row) { row = el('div', { class: 'grid3' }); body.append(row); }
          row.append(node);
        } else { row = null; body.append(node); }
      });
      card.append(body);
      form.append(card);
    });

    // превью
    const pv = el('section', { class: 'card preview' });
    function paintPreview() {
      const priceKey = pk('priceKey', 'price'), oldKey = pk('oldPriceKey', 'old'), newKey = pk('newKey', 'isNew');
      const img = productThumb(p);
      const sale = p[oldKey] && p[priceKey] ? Math.round((1 - p[priceKey] / p[oldKey]) * 100) : 0;
      put(pv, el('p', { class: 'sec-title' }, 'Так в каталоге'),
        el('div', { class: 'pv-img' }, img ? el('img', { src: img, alt: '' }) : null,
          sale > 0 ? el('span', { class: 'pv-badge sale' }, '−' + sale + '%') : p[newKey] ? el('span', { class: 'pv-badge' }, S.cfg.newLabel) : null),
        el('p', { class: 'pv-name' }, clean(p[title]) || 'Название товара'),
        el('p', { class: 'pv-price' }, p[priceKey] ? rub(p[priceKey]) : '— ₽', p[oldKey] ? el('s', {}, rub(p[oldKey])) : null),
        p.hidden ? el('p', { class: 'pv-hidden' }, 'Скрыт — покупатели его не видят') : null,
        orig && !p.hidden ? el('a', { class: 'btn btn--line btn--sm', style: 'margin-top:12px', target: '_blank', rel: 'noopener', href: '../product.html?id=' + encodeURIComponent(orig.id) }, icon('ext'), 'Открыть на сайте') : null);
    }
    paintPreview();

    const saveBtn = el('button', { class: 'btn', type: 'button', onclick: save }, 'Сохранить');
    const delBtn = orig ? el('button', { class: 'btn btn--danger', type: 'button', onclick: del }, 'Удалить товар') : null;
    main.append(el('div', { class: 'cols' }, form, el('aside', {}, pv)),
      el('div', { class: 'savebar' }, dirtyEl, el('div', { class: 'right' }, delBtn, saveBtn)));

    async function save() {
      saveBtn.disabled = true;
      try {
        const d = await api('product.save', { body: { product: p } });
        S.dirty = false; dirtyEl.hidden = true;
        await loadCatalog(true);
        toast('Сохранено — на сайте уже обновилось');
        if (!orig) { location.hash = '#/products/' + encodeURIComponent(d.product.id); }
        else { Object.assign(p, d.product); paintPreview(); $('.top h1', main).textContent = clean(d.product[title]); }
      } catch (e) { toast(e.message, true); }
      saveBtn.disabled = false;
    }
    async function del() {
      if (!confirm('Удалить «' + clean(orig[title]) + '» насовсем? Если товар просто закончился, лучше «Скрыть с сайта».')) return;
      try { await api('product.delete', { body: { id: orig.id } }); S.dirty = false; await loadCatalog(true); toast('Товар удалён'); location.hash = '#/products'; }
      catch (e) { toast(e.message, true); }
    }
  }

  /* ---------- поля формы по типам ---------- */
  function fieldWrap(f, input, extra) {
    return el('label', { class: 'field' }, el('span', {}, f.label, f.required ? '' : null), input, extra || null, f.hint ? el('span', { class: 'hint' }, f.hint) : null);
  }
  function optionsOf(f) {
    if (f.options === 'cats') return S.catalog.cats.map(c => [c.id, c.name + (c.hidden ? ' (скрыт)' : '')]);
    if (f.options === 'lines') return S.catalog.lines.map(c => [c.id, c.name]);
    return (f.options || []).map(o => (Array.isArray(o) ? o : [o, o]));
  }

  function editor(f, obj, touch, product) {
    const set = v => { obj[f.key] = v; touch(); };
    const v = obj[f.key];
    switch (f.type) {
      case 'text':
        return fieldWrap(f, el('input', { class: 'input', value: clean(v), maxlength: f.max || 300, placeholder: f.placeholder || null, oninput: e => set(e.target.value) }));
      case 'textarea':
        return fieldWrap(f, el('textarea', { class: 'textarea', rows: 4, maxlength: f.max || 5000, oninput: e => set(e.target.value) }, v || ''));
      case 'money':
      case 'number': {
        const inp = el('input', { class: 'input', inputmode: 'numeric', value: v == null ? '' : String(v), placeholder: f.type === 'money' ? '0' : null,
          oninput: e => { const n = e.target.value.replace(/[^\d]/g, ''); set(n === '' ? null : +n); } });
        return fieldWrap(f, inp);
      }
      case 'bool':
        return el('div', { class: 'field' }, el('label', { class: 'toggle' }, el('input', { type: 'checkbox', checked: !!v, onchange: e => set(e.target.checked) }), el('i'), el('b', {}, f.label)),
          f.hint ? el('span', { class: 'hint' }, f.hint) : null);
      case 'select':
        return fieldWrap(f, el('select', { class: 'select', onchange: e => set(e.target.value || null) },
          el('option', { value: '' }, '— не выбрано —'), optionsOf(f).map(([id, name]) => el('option', { value: id, selected: id === v }, name))));
      case 'sizes': {
        const cur = new Set(v || []);
        return el('div', { class: 'field' }, el('span', {}, f.label),
          el('div', { class: 'sizes' }, optionsOf(f).map(([id, name]) => el('label', {}, el('input', { type: 'checkbox', checked: cur.has(id), onchange: e => {
            e.target.checked ? cur.add(id) : cur.delete(id);
            set(optionsOf(f).map(o => o[0]).filter(s => cur.has(s)));
            document.dispatchEvent(new CustomEvent('sizes-changed'));
          } }), el('span', {}, name)))),
          el('span', { class: 'hint' }, f.hint || 'Отметьте размеры, которые бывают у этой вещи. Наличие по каждому — ниже, в цветах'));
      }
      case 'stock': {
        const box = el('div', { class: 'stock' });
        const mode = S.cfg.stockMode;
        const paint = () => {
          const keys = f.options ? optionsOf(f) : (product[f.sizesFrom || 'sizes'] || []).map(s => [s, s]);
          const st = obj[f.key] || {};
          if (!keys.length) { put(box, el('span', { class: 'hint' }, 'Сначала отметьте размеры выше')); return; }
          put(box, ...keys.map(([k, name]) => {
            if (mode === 'count') return el('label', { class: 'cnt' }, el('b', {}, name), el('input', { class: 'input input--sm', inputmode: 'numeric', value: st[k] ?? 0, oninput: e => { st[k] = +e.target.value.replace(/\D/g, '') || 0; set(st); } }));
            const on = st[k] !== false;
            return el('button', { type: 'button', class: on ? null : 'is-off', title: on ? 'Есть — нажмите, если закончился' : 'Нет — нажмите, если появился', onclick: () => { st[k] = !on; set(st); paint(); } }, name);
          }));
          obj[f.key] = st;
        };
        paint();
        const onSizes = () => { if (!box.isConnected) { document.removeEventListener('sizes-changed', onSizes); return; } paint(); };
        document.addEventListener('sizes-changed', onSizes);
        return el('div', { class: 'field' }, el('span', {}, f.label), box,
          el('span', { class: 'hint' }, mode === 'count' ? 'Сколько штук каждого размера. 0 — на сайте размер будет недоступен' : 'Зелёный — есть, серый зачёркнутый — закончился. Нажмите, чтобы переключить'));
      }
      case 'color': {
        const hex = el('input', { class: 'input', value: v && v[0] === '#' ? v : '', placeholder: '#000000', maxlength: 7, style: 'max-width:120px',
          oninput: e => { if (/^#[0-9a-f]{6}$/i.test(e.target.value)) { picker.value = e.target.value; set(e.target.value.toLowerCase()); } } });
        const picker = el('input', { type: 'color', value: v && v[0] === '#' ? v : '#888888', oninput: e => { hex.value = e.target.value; set(e.target.value); } });
        // особые значения вместо цвета: ['stripe'] или [['stripe', 'Полоска']]
        const specials = (f.specials || []).map(s => Array.isArray(s) ? s : [s, s]).map(([sv, sl]) => el('label', { class: 'check' }, el('input', { type: 'checkbox', checked: v === sv, onchange: e => set(e.target.checked ? sv : (hex.value || null)) }), sl || sv));
        return el('div', { class: 'field' }, el('span', {}, f.label), el('div', { class: 'colorf' }, picker, hex, specials), f.hint ? el('span', { class: 'hint' }, f.hint) : null);
      }
      case 'html': return fieldRte(f, obj, touch);
      case 'pairs': {
        const list = (obj[f.key] = (v || []).map(x => [x[0], x[1]]));
        const box = el('div', { class: 'pairs' });
        const paint = () => put(box, ...list.map((pr, i) => el('div', { class: 'pair' },
          el('input', { class: 'input', value: clean(pr[0]), placeholder: (f.placeholder || [])[0] || '', oninput: e => { pr[0] = e.target.value; touch(); } }),
          el('input', { class: 'input', value: clean(pr[1]), placeholder: (f.placeholder || [])[1] || '', oninput: e => { pr[1] = e.target.value; touch(); } }),
          el('button', { class: 'icon-x', type: 'button', title: 'Убрать', onclick: () => { list.splice(i, 1); touch(); paint(); } }, '×'))),
          el('div', {}, el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => { list.push(['', '']); paint(); } }, icon('plus'), 'Добавить строку')));
        paint();
        return el('div', { class: 'field' }, el('span', {}, f.label), box, f.hint ? el('span', { class: 'hint' }, f.hint) : null);
      }
      case 'list': {
        const list = (obj[f.key] = (v || []).slice());
        const box = el('div', { class: 'pairs' });
        const paint = () => put(box, ...list.map((x, i) => el('div', { class: 'pair', style: 'grid-template-columns:minmax(0,1fr) 36px' },
          el('input', { class: 'input', value: clean(x), oninput: e => { list[i] = e.target.value; touch(); } }),
          el('button', { class: 'icon-x', type: 'button', onclick: () => { list.splice(i, 1); touch(); paint(); } }, '×'))),
          el('div', {}, el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => { list.push(''); paint(); } }, icon('plus'), 'Добавить')));
        paint();
        return el('div', { class: 'field' }, el('span', {}, f.label), box, f.hint ? el('span', { class: 'hint' }, f.hint) : null);
      }
      case 'declaration': {
        const d = (obj[f.key] = Object.assign({ num: '', url: '' }, v || {}));
        return el('div', { class: 'field' }, el('span', {}, f.label), el('div', { class: 'grid2' },
          el('input', { class: 'input', value: d.num || '', placeholder: 'Номер, например ЕАЭС N RU Д-RU.…', oninput: e => { d.num = e.target.value; touch(); } }),
          el('input', { class: 'input', value: d.url || '', placeholder: 'Ссылка на запись в реестре', inputmode: 'url', oninput: e => { d.url = e.target.value; touch(); } })),
          f.hint ? el('span', { class: 'hint' }, f.hint) : null);
      }
      case 'photos': return fieldPhotos(f, obj, touch, product);
      case 'image': return fieldImage(f, obj, touch, product);
      case 'variants': return fieldVariants(f, obj, touch, product);
    }
    return el('div');
  }

  function fieldRte(f, obj, touch) {
    const body = el('div', { class: 'rte__body', contenteditable: 'true', html: obj[f.key] || '' });
    body.addEventListener('input', () => { obj[f.key] = body.innerHTML; touch(); });
    body.addEventListener('paste', e => { e.preventDefault(); document.execCommand('insertText', false, (e.clipboardData || window.clipboardData).getData('text/plain')); });
    const cmd = (c, a) => { body.focus(); document.execCommand(c, false, a); obj[f.key] = body.innerHTML; touch(); };
    const bar = el('div', { class: 'rte__bar' },
      el('button', { type: 'button', title: 'Жирный', onclick: () => cmd('bold') }, el('b', {}, 'Ж')),
      el('button', { type: 'button', title: 'Курсив', onclick: () => cmd('italic') }, el('i', {}, 'К')),
      el('button', { type: 'button', title: 'Список', onclick: () => cmd('insertUnorderedList') }, '• список'),
      el('button', { type: 'button', title: 'Ссылка', onclick: () => { const u = prompt('Ссылка (https://…)'); if (u) cmd('createLink', u); } }, 'ссылка'),
      el('button', { type: 'button', title: 'Убрать оформление', onclick: () => cmd('removeFormat') }, 'очистить'));
    return el('div', { class: 'field' }, el('span', {}, f.label), el('div', { class: 'rte' }, bar, body), f.hint ? el('span', { class: 'hint' }, f.hint) : null);
  }

  async function upload(kind, file, hint) {
    const fd = new FormData();
    fd.append('file', file);
    fd.append('kind', kind);
    fd.append('hint', hint || '');
    return api('upload', { form: fd });
  }

  function fieldPhotos(f, obj, touch, product) {
    obj[f.key] = obj[f.key] || [];
    const grid = el('div', { class: 'photos' });
    const kind = f.kind || 'photo';
    const paint = () => {
      const list = obj[f.key];
      const tiles = list.map((base, i) => {
        const isHover = f.hoverKey && (obj[f.hoverKey] ?? 1) === i && list.length > 1;
        return el('div', { class: 'ph' + (i === 0 ? ' is-main' : ''), draggable: 'true', dataset: { id: String(i) } },
          el('img', { src: asset(kind, base), alt: '' }),
          i === 0 ? el('span', { class: 'ph__badge' }, 'главное') : null,
          f.hoverKey && i > 0 ? el('button', { type: 'button', class: 'ph__hover' + (isHover ? ' is-on' : ''), title: 'Это фото показывается при наведении в каталоге', onclick: () => { obj[f.hoverKey] = i; touch(); paint(); } }, isHover ? 'при наведении ✓' : 'при наведении') : null,
          el('button', { type: 'button', class: 'ph__del', title: 'Убрать фото', onclick: () => { list.splice(i, 1); if (f.hoverKey && obj[f.hoverKey] >= list.length) obj[f.hoverKey] = Math.max(0, list.length - 1); touch(); paint(); } }, '×'));
      });
      const inp = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', multiple: true });
      const add = el('label', { class: 'add-ph' }, inp, el('span', {}, el('b', {}, '+'), el('br'), 'Добавить фото'));
      inp.addEventListener('change', async () => {
        const files = [...inp.files];
        if (!files.length) return;
        add.classList.add('is-busy');
        for (const [n, file] of files.entries()) {
          $('span', add).replaceChildren('Загружаю ' + (n + 1) + ' из ' + files.length + '…');
          try { const d = await upload(kind, file, product[pk('title', 'name')] || ''); obj[f.key].push(d.value); touch(); }
          catch (e) { toast(file.name + ': ' + e.message, true); }
        }
        paint();
      });
      put(grid, ...tiles, add);
      // перетаскивание порядка
      let from = null;
      $$('.ph', grid).forEach(t => {
        t.addEventListener('dragstart', e => { from = +t.dataset.id; t.classList.add('is-drag'); e.dataTransfer.setData('text/plain', ''); });
        t.addEventListener('dragend', () => t.classList.remove('is-drag'));
        t.addEventListener('dragover', e => { e.preventDefault(); t.classList.add('is-over'); });
        t.addEventListener('dragleave', () => t.classList.remove('is-over'));
        t.addEventListener('drop', e => {
          e.preventDefault(); t.classList.remove('is-over');
          const to = +t.dataset.id;
          if (from === null || from === to) return;
          const list = obj[f.key];
          const hoverBase = f.hoverKey ? list[obj[f.hoverKey]] : null;
          const [m] = list.splice(from, 1);
          list.splice(to, 0, m);
          if (hoverBase) obj[f.hoverKey] = Math.max(0, list.indexOf(hoverBase));
          touch(); paint();
        });
      });
    };
    paint();
    return el('div', { class: 'field' }, el('span', {}, f.label), grid, f.hint ? el('span', { class: 'hint' }, f.hint) : null);
  }

  function fieldImage(f, obj, touch, product) {
    const box = el('div', { class: 'img1' });
    const kind = f.kind || 'image';
    const paint = () => {
      const v = obj[f.key];
      const inp = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp' });
      inp.addEventListener('change', async () => {
        const file = inp.files[0]; if (!file) return;
        lab.classList.add('is-busy');
        try { const d = await upload(kind, file, (product && product[pk('title', 'name')]) || ''); obj[f.key] = d.value; touch(); }
        catch (e) { toast(e.message, true); }
        paint();
      });
      const lab = el('label', { class: 'add-ph', style: 'width:110px;flex:none' }, inp, el('span', {}, el('b', {}, '+'), el('br'), v ? 'Заменить' : 'Загрузить'));
      put(box, 
        v ? el('div', { class: 'ph' }, el('img', { src: asset(kind, v), alt: '' }), el('button', { type: 'button', class: 'ph__del', title: 'Убрать', onclick: () => { obj[f.key] = null; touch(); paint(); } }, '×')) : null,
        lab);
    };
    paint();
    return el('div', { class: 'field' }, el('span', {}, f.label), box, f.hint ? el('span', { class: 'hint' }, f.hint) : null);
  }

  function fieldVariants(f, obj, touch, product) {
    obj[f.key] = obj[f.key] || [];
    const box = el('div');
    const paint = () => {
      const list = obj[f.key];
      put(box, ...list.map((v, i) => {
        const nameOf = () => clean(v.color) || (f.itemLabel || 'Вариант') + ' ' + (i + 1);
        const head = el('div', { class: 'variant__head' },
          v.swatch && v.swatch[0] === '#' ? el('span', { class: 'sw', style: 'background:' + v.swatch }) : null,
          el('b', {}, nameOf()),
          el('div', { class: 'act' },
            i > 0 ? el('button', { class: 'btn btn--ghost btn--sm', type: 'button', title: 'Выше', onclick: () => { [list[i - 1], list[i]] = [list[i], list[i - 1]]; touch(); paint(); } }, '↑') : null,
            i < list.length - 1 ? el('button', { class: 'btn btn--ghost btn--sm', type: 'button', title: 'Ниже', onclick: () => { [list[i + 1], list[i]] = [list[i], list[i + 1]]; touch(); paint(); } }, '↓') : null,
            list.length > 1 ? el('button', { class: 'btn btn--danger btn--sm', type: 'button', onclick: () => { if (confirm('Убрать «' + nameOf() + '» вместе с его фото?')) { list.splice(i, 1); touch(); paint(); } } }, 'Убрать') : null));
        const fields = el('div', { class: 'stack' });
        const touchV = () => { touch(); $('b', head).textContent = nameOf(); };
        const two = el('div', { class: 'grid2' });
        f.fields.forEach(sf => {
          const node = editor(sf, v, touchV, product);
          if (sf.type === 'text' || sf.type === 'color') two.append(node); else fields.append(node);
        });
        if (two.children.length) fields.prepend(two);
        return el('div', { class: 'variant' }, head, fields);
      }), el('div', { style: 'margin-top:12px' }, el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => { list.push(blankVariant(f)); touch(); paint(); } }, icon('plus'), 'Добавить ' + (f.itemLabel || 'вариант').toLowerCase())));
    };
    paint();
    return el('div', { class: 'field' }, box);
  }

  /* ================= разделы и линейки ================= */
  async function viewCats() {
    const main = shell('cats');
    top(main, label('cats', 'Разделы') + (S.catalog?.lines?.length || S.cfg.collections.lines ? ' и ' + label('lines', 'линейки').toLowerCase() : ''));
    const ld = loading(main);
    try { await loadCatalog(true); } catch (e) { ld.textContent = e.message; return; }
    ld.remove();
    ['cats', 'lines'].forEach(name => {
      if (!S.cfg.collections[name]) return;
      main.append(collectionCard(name));
    });
  }
  function collectionCard(name) {
    const C = S.catalog;
    const fields = S.cfg.collections[name];
    const imgF = fields.find(f => f.type === 'image');
    const key = name === 'cats' ? pk('catKey', 'cat') : pk('lineKey', 'line');
    const list = clone(C[name]);
    const box = el('div', { class: 'list-edit' });
    const card = el('section', { class: 'card' }, el('h2', {}, label(name, name === 'cats' ? 'Разделы' : 'Линейки')),
      el('p', { class: 'hint', style: 'margin:-8px 0 14px' }, 'Порядок здесь — порядок на сайте. Перетащите строку, чтобы переставить. Скрытый раздел пропадает с сайта вместе с товарами.'), box);
    let dirty = false;
    const saveBtn = el('button', { class: 'btn', type: 'button', disabled: true, onclick: save });
    saveBtn.textContent = 'Сохранить';
    const mark = () => { dirty = true; saveBtn.disabled = false; };
    const paint = () => {
      put(box, ...list.map((x, i) => {
        const n = C.products.filter(p => p[key] === x.id).length;
        let tile = null;
        if (imgF) {
          const inp = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', onchange: async () => {
            try { const d = await upload(imgF.kind, inp.files[0], x.name); x[imgF.key] = d.value; mark(); paint(); } catch (e) { toast(e.message, true); }
          } });
          tile = x[imgF.key] ? el('label', { title: 'Заменить фото', style: 'cursor:pointer' }, inp, el('img', { class: 'tile', src: asset(imgF.kind, x[imgF.key]), alt: '' }))
            : el('label', { class: 'tile-add' }, inp, 'фото');
        }
        return el('div', { class: 'le' + (imgF ? '' : ' le--noimg'), draggable: 'true', dataset: { id: String(i) } },
          el('span', { class: 'drag', title: 'Перетащите' }, '⋮⋮'), tile,
          el('input', { class: 'input', value: x.name || '', placeholder: 'Название', oninput: e => { x.name = e.target.value; mark(); } }),
          el('label', { class: 'toggle', title: 'Показывать на сайте' }, el('input', { type: 'checkbox', checked: !x.hidden, onchange: e => { x.hidden = !e.target.checked; mark(); } }), el('i')),
          x.id ? el('a', { class: 'cnt', href: '#/products', title: 'Показать эти товары', onclick: () => { sessionStorage.setItem(name === 'cats' ? 'prCat' : 'prLine', x.id); sessionStorage.setItem(name === 'cats' ? 'prLine' : 'prCat', ''); } },
            n + ' ' + plural(n, 'товар', 'товара', 'товаров') + ' →') : el('span', { class: 'cnt' }, 'новый'),
          el('button', { class: 'icon-x', type: 'button', title: n ? 'В нём есть товары — можно только скрыть' : 'Удалить', disabled: n > 0, onclick: () => { list.splice(i, 1); mark(); paint(); } }, '×'));
      }));
      let from = null;
      $$('.le', box).forEach(r => {
        r.addEventListener('dragstart', e => { from = +r.dataset.id; r.classList.add('is-drag'); e.dataTransfer.setData('text/plain', ''); });
        r.addEventListener('dragend', () => r.classList.remove('is-drag'));
        r.addEventListener('dragover', e => { e.preventDefault(); r.classList.add('is-over'); });
        r.addEventListener('dragleave', () => r.classList.remove('is-over'));
        r.addEventListener('drop', e => { e.preventDefault(); r.classList.remove('is-over'); const to = +r.dataset.id; if (from === null || from === to) return; const [m] = list.splice(from, 1); list.splice(to, 0, m); mark(); paint(); });
      });
    };
    paint();
    card.append(el('div', { style: 'display:flex;gap:10px;margin-top:14px;flex-wrap:wrap' },
      el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => { list.push({ id: '', name: '', hidden: false }); mark(); paint(); $$('.le input.input', box).pop().focus(); } }, icon('plus'), 'Добавить'),
      el('span', { style: 'flex:1' }), saveBtn));
    async function save() {
      saveBtn.disabled = true;
      try { const d = await api('collection.save', { body: { name, items: list } }); C[name] = d.items; list.splice(0, list.length, ...clone(d.items)); dirty = false; paint(); toast('Сохранено'); }
      catch (e) { toast(e.message, true); saveBtn.disabled = false; }
    }
    return card;
  }

  /* ================= акции ================= */
  async function viewPromos() {
    const main = shell('promos');
    top(main, 'Акции и промокоды');
    const ld = loading(main);
    let pr;
    try { pr = (await api('promos.get')).promos; } catch (e) { ld.textContent = e.message; return; }
    ld.remove();
    const saveBtn = el('button', { class: 'btn', type: 'button', onclick: save }, 'Сохранить');
    const dirtyEl = el('span', { class: 'dirty', hidden: true }, 'Есть несохранённые изменения');
    const touch = () => { S.dirty = true; dirtyEl.hidden = false; };
    // правила
    const rules = el('div');
    (S.cfg.promoRules || []).forEach(r => {
      const x = (pr.rules[r.key] = pr.rules[r.key] || { on: false });
      rules.append(el('div', { class: 'rule' },
        el('label', { class: 'toggle', style: 'flex:1 1 320px' }, el('input', { type: 'checkbox', checked: !!x.on, onchange: e => { x.on = e.target.checked; touch(); } }), el('i'), el('b', {}, r.label)),
        Object.entries(r.params || {}).map(([k, d]) => el('label', { class: 'field' }, el('span', {}, d.label),
          el('input', { class: 'input', inputmode: 'numeric', value: x[k] ?? d.default, oninput: e => { x[k] = +e.target.value.replace(/\D/g, '') || 0; touch(); } })))));
    });
    // промокоды
    const codes = el('div', { class: 'codes' });
    const paintCodes = () => {
      put(codes, ...pr.codes.map((c, i) => el('div', { class: 'code' },
        el('label', { class: 'field' }, el('span', {}, 'Промокод'), el('input', { class: 'input', value: c.code || '', placeholder: 'SALE10', style: 'text-transform:uppercase', oninput: e => { c.code = e.target.value.toUpperCase(); touch(); } })),
        el('label', { class: 'field' }, el('span', {}, 'Скидка'), el('select', { class: 'select', onchange: e => { c.type = e.target.value; touch(); } },
          el('option', { value: 'pct', selected: c.type !== 'rub' }, 'в %'), el('option', { value: 'rub', selected: c.type === 'rub' }, 'в ₽'))),
        el('label', { class: 'field' }, el('span', {}, 'Размер'), el('input', { class: 'input', inputmode: 'numeric', value: c.value || '', oninput: e => { c.value = +e.target.value.replace(/\D/g, '') || 0; touch(); } })),
        el('label', { class: 'field' }, el('span', {}, 'Действует с'), el('input', { class: 'input', type: 'date', value: c.from || '', onchange: e => { c.from = e.target.value || null; touch(); } })),
        el('label', { class: 'field' }, el('span', {}, 'по'), el('input', { class: 'input', type: 'date', value: c.to || '', onchange: e => { c.to = e.target.value || null; touch(); } })),
        el('label', { class: 'field' }, el('span', {}, 'От суммы, ₽'), el('input', { class: 'input', inputmode: 'numeric', value: c.min || '', placeholder: 'любая', oninput: e => { c.min = +e.target.value.replace(/\D/g, '') || null; touch(); } })),
        el('label', { class: 'field' }, el('span', {}, 'Сколько раз'), el('input', { class: 'input', inputmode: 'numeric', value: c.limit || '', placeholder: 'без лимита', oninput: e => { c.limit = +e.target.value.replace(/\D/g, '') || null; touch(); } })),
        el('div', { style: 'display:flex;align-items:center;gap:6px;padding-bottom:4px' },
          el('label', { class: 'toggle', title: 'Действует' }, el('input', { type: 'checkbox', checked: c.active !== false, onchange: e => { c.active = e.target.checked; touch(); } }), el('i')),
          el('button', { class: 'icon-x', type: 'button', title: 'Удалить', onclick: () => { pr.codes.splice(i, 1); touch(); paintCodes(); } }, '×')),
        c.used ? el('span', { class: 'used', style: 'grid-column:1/-1' }, 'Использован ' + c.used + ' ' + plural(c.used, 'раз', 'раза', 'раз')) : null)));
    };
    paintCodes();
    // без постоянных акций здесь null — сам main.append вывел бы его текстом «null»
    main.append(...[
      S.cfg.promoRules?.length ? el('section', { class: 'card' }, el('h2', {}, 'Постоянные акции'), rules) : null,
      el('section', { class: 'card' }, el('h2', {}, 'Промокоды'),
        el('p', { class: 'hint', style: 'margin:-8px 0 14px' }, 'Покупатель вводит промокод при оформлении — скидка считается сама. Код без дат действует всегда, пока включён.'),
        codes, el('div', { style: 'margin-top:12px' }, el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: () => { pr.codes.push({ code: '', type: 'pct', value: 10, active: true }); touch(); paintCodes(); } }, icon('plus'), 'Добавить промокод'))),
      el('div', { class: 'savebar' }, dirtyEl, el('div', { class: 'right' }, saveBtn))].filter(Boolean));
    async function save() {
      saveBtn.disabled = true;
      try { pr = (await api('promos.save', { body: pr })).promos; S.dirty = false; dirtyEl.hidden = true; paintCodes(); toast('Сохранено — на сайте уже действует'); }
      catch (e) { toast(e.message, true); }
      saveBtn.disabled = false;
    }
  }

  /* ================= настройки ================= */
  async function viewSettings() {
    const main = shell('settings');
    top(main, 'Настройки');
    const ld = loading(main);
    let s;
    try { s = (await api('settings.get')).settings; } catch (e) { ld.textContent = e.message; return; }
    ld.remove();
    s.site = s.site || {}; s.notify = s.notify || {};
    const dirtyEl = el('span', { class: 'dirty', hidden: true }, 'Есть несохранённые изменения');
    const touch = () => { S.dirty = true; dirtyEl.hidden = false; };
    (S.cfg.settings || []).forEach(g => {
      const grid = el('div', { class: 'grid2' });
      g.fields.forEach(f => grid.append(editor(f, s.site, touch, s.site)));
      main.append(el('section', { class: 'card' }, el('h2', {}, g.title), grid));
    });
    const n = s.notify;
    const testBtn = el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: async () => {
      if (S.dirty) { toast('Сначала сохраните настройки', true); return; }
      try { await api('settings.test', { body: {} }); toast('Отправил проверочное сообщение — посмотрите в Telegram'); } catch (e) { toast(e.message, true); }
    } }, 'Проверить Telegram');
    if (S.cfg.notifyCard) main.append(el('section', { class: 'card' }, el('h2', {}, 'Уведомления о новых заказах'),
      el('div', { class: 'grid2' },
        fieldWrap({ label: 'Почта для заказов', hint: 'Сюда приходит заказ целиком: состав, контакты, адрес' },
          el('input', { class: 'input', type: 'email', value: n.email || '', placeholder: 'shop@example.com', oninput: e => { n.email = e.target.value; touch(); } })),
        el('div'),
        fieldWrap({ label: 'Токен Telegram-бота', hint: 'Бот присылает номер заказа, состав и сумму — без имени и телефона покупателя' },
          el('input', { class: 'input', value: n.tg_token || '', placeholder: '123456789:AA…', autocomplete: 'off', oninput: e => { n.tg_token = e.target.value; touch(); } })),
        fieldWrap({ label: 'ID чата в Telegram', hint: 'Можно несколько через запятую: владелец, менеджер. Каждый сначала нажимает «Запустить» в боте' },
          el('input', { class: 'input', value: n.tg_chat || '', placeholder: '123456789, 987654321', oninput: e => { n.tg_chat = e.target.value; touch(); } }))),
      el('div', { style: 'margin-top:14px' }, testBtn)));
    const saveBtn = el('button', { class: 'btn', type: 'button', onclick: async () => {
      saveBtn.disabled = true;
      try { await api('settings.save', { body: s }); S.dirty = false; dirtyEl.hidden = true; toast('Сохранено'); } catch (e) { toast(e.message, true); }
      saveBtn.disabled = false;
    } }, 'Сохранить');
    main.append(el('div', { class: 'savebar' }, dirtyEl, el('div', { class: 'right' }, saveBtn)));
  }

  /* ================= доступы ================= */
  async function viewUsers() {
    const main = shell('users');
    top(main, 'Доступы');
    const ld = loading(main);
    let list;
    try { list = (await api('users.list')).users; } catch (e) { ld.textContent = e.message; return; }
    ld.remove();
    const tbody = el('tbody');
    const paint = () => put(tbody, ...list.map(u => el('tr', { style: 'cursor:default' },
      el('td', {}, el('b', {}, u.name), el('div', { class: 'sm' }, u.login)),
      el('td', {}, u.roleName),
      el('td', { class: 'r' },
        el('button', { class: 'btn btn--line btn--sm', type: 'button', onclick: async () => {
          const pw = prompt('Новый пароль для ' + u.name + ' (от 8 символов)'); if (!pw) return;
          try { await api('users.save', { body: { login: u.login, name: u.name, role: u.role, password: pw } }); toast('Пароль изменён — передайте его лично'); } catch (e) { toast(e.message, true); }
        } }, 'Сменить пароль'), ' ',
        u.login !== S.user.login ? el('button', { class: 'btn btn--danger btn--sm', type: 'button', onclick: async () => {
          if (!confirm('Закрыть доступ для ' + u.name + '?')) return;
          try { await api('users.delete', { body: { login: u.login } }); list = list.filter(x => x.login !== u.login); paint(); toast('Доступ закрыт'); } catch (e) { toast(e.message, true); }
        } }, 'Удалить') : null))));
    paint();
    const form = el('form', { class: 'grid2', onsubmit: async e => {
      e.preventDefault();
      const b = Object.fromEntries(new FormData(form).entries());
      try { const d = await api('users.save', { body: b }); list = list.filter(x => x.login !== d.user.login).concat(d.user); paint(); form.reset(); toast('Доступ создан — передайте логин и пароль сотруднику лично'); }
      catch (ex) { toast(ex.message, true); }
    } },
      fieldWrap({ label: 'Имя' }, el('input', { class: 'input', name: 'name', required: true, placeholder: 'Например, Ольга' })),
      fieldWrap({ label: 'Роль', hint: (S.cfg.roleHint || 'Менеджер видит заказы, товары и разделы. Владелец — ещё акции, настройки и доступы') },
        el('select', { class: 'select', name: 'role' }, el('option', { value: 'manager' }, 'Менеджер'), el('option', { value: 'owner' }, 'Владелец'))),
      fieldWrap({ label: 'Логин', hint: 'Латиницей: olga, manager2' }, el('input', { class: 'input', name: 'login', required: true, autocomplete: 'off', autocapitalize: 'none', pattern: '[A-Za-z0-9._-]{3,32}' })),
      fieldWrap({ label: 'Пароль', hint: 'От 8 символов' }, el('input', { class: 'input', name: 'password', type: 'text', required: true, minlength: 8, autocomplete: 'new-password' })),
      el('div', {}, el('button', { class: 'btn', type: 'submit' }, 'Добавить доступ')));
    main.append(el('table', { class: 'table' }, el('thead', {}, el('tr', {}, el('th', {}, 'Сотрудник'), el('th', {}, 'Роль'), el('th', {}))), tbody),
      el('section', { class: 'card', style: 'margin-top:16px' }, el('h2', {}, 'Новый доступ'), form));
  }

  function viewAccount() {
    const main = shell('');
    top(main, 'Смена пароля');
    const form = el('form', { class: 'card stack', style: 'max-width:440px', onsubmit: async e => {
      e.preventDefault();
      const b = Object.fromEntries(new FormData(form).entries());
      if (b.new !== b.new2) { toast('Новые пароли не совпадают', true); return; }
      try { await api('me.password', { body: b }); form.reset(); toast('Пароль изменён'); } catch (ex) { toast(ex.message, true); }
    } },
      fieldWrap({ label: 'Текущий пароль' }, el('input', { class: 'input', name: 'old', type: 'password', required: true, autocomplete: 'current-password' })),
      fieldWrap({ label: 'Новый пароль', hint: 'От 8 символов' }, el('input', { class: 'input', name: 'new', type: 'password', required: true, minlength: 8, autocomplete: 'new-password' })),
      fieldWrap({ label: 'Новый пароль ещё раз' }, el('input', { class: 'input', name: 'new2', type: 'password', required: true, autocomplete: 'new-password' })),
      el('div', {}, el('button', { class: 'btn', type: 'submit' }, 'Сменить пароль')));
    main.append(form);
  }

  /* «Глаз» в полях пароля: показать или скрыть введённое (добавлено для «есть привезём»).
     Срабатывает для любого поля пароля, которое появится на странице: вход, создание владельца, смена пароля, доступы. */
  const EYE_ON = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
  const EYE_OFF = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.6 5.1A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-2.9 3.9M6.6 6.6C3.9 8.4 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/><path d="M3 3l18 18"/></svg>';
  function addEyes(root) {
    root.querySelectorAll('input[type="password"]:not([data-eye])').forEach(inp => {
      inp.dataset.eye = '1';
      const wrap = document.createElement('span'); wrap.className = 'pw';
      inp.replaceWith(wrap); wrap.append(inp);
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'pw__eye'; b.innerHTML = EYE_ON;
      b.setAttribute('aria-label', 'Показать пароль'); b.setAttribute('aria-pressed', 'false');
      b.addEventListener('click', () => {
        const show = inp.type === 'password';
        inp.type = show ? 'text' : 'password';
        b.innerHTML = show ? EYE_OFF : EYE_ON;
        b.setAttribute('aria-label', show ? 'Скрыть пароль' : 'Показать пароль');
        b.setAttribute('aria-pressed', String(show));
        inp.focus();
      });
      wrap.append(b);
    });
  }
  new MutationObserver(() => addEyes(document)).observe(document.body, { childList: true, subtree: true });
  addEyes(document);

  boot().then(refreshNew);
})();
