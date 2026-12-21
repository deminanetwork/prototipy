/* «есть привезём» — общая логика прототипа: шапка, подвал, корзина, каталог. */
(function () {
  var S = window.SHOP, T = window.typo || function (s) { return s; };
  /* телефон и часы работы меняются в кабинете (Настройки → Контакты), сюда приходят через js/data.php */
  var CT = S.contacts || {}, PHONE = CT.phone || '8 933 982-40-41', PHONE_HREF = 'tel:' + (CT.tel || '+79339824041');
  var OPEN = CT.open || '8:00', CLOSE = CT.close || '20:00';
  /* ===== Условия доставки. Меняются в кабинете (Настройки), приходят в S.dlv; ниже — запасные значения. =====
     Цифры на главной, в каталоге, на странице «Доставка и оплата», в корзине и при оформлении
     берутся отсюда (в HTML они помечены data-dlv="…"). Оферту при изменениях правим отдельно. */
  var DLV = S.dlv || {
    free: 2000,                 /* бесплатная доставка от этой суммы, ₽ */
    min: 900,                   /* минимальный заказ, ₽ */
    jub: 99,                    /* доставка по Юбилейному, ₽ */
    city: 199,                  /* доставка по другим районам Саратова, ₽ */
    slots: [                    /* интервалы доставки и до скольки на них принимаем заказ на сегодня */
      { from: '10:00', to: '14:00', until: '13:00' },
      { from: '16:00', to: '20:00', until: '19:00' }
    ]
  };
  var FREE_FROM = DLV.free, ZONES = { jub: { name: 'Юбилейный', price: DLV.jub }, city: { name: 'Другой район Саратова', price: DLV.city } };
  function rubNb(n) { return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0') + '\u00a0₽'; }
  function dlvText(k) {
    var m = /^(slot|until)(\d)$/.exec(k);
    if (m) { var sl = DLV.slots[m[2] - 1]; return sl ? (m[1] === 'slot' ? sl.from + '–' + sl.to : sl.until) : ''; }
    return DLV[k] != null ? rubNb(DLV[k]) : '';
  }
  function fillDlv() { document.querySelectorAll('[data-dlv]').forEach(function (el) { var v = dlvText(el.getAttribute('data-dlv')); if (v) el.textContent = v; }); }
  var byId = {}; S.products.forEach(function (p) { byId[p.id] = p; });
  var catName = {}; S.cats.forEach(function (c) { catName[c.id] = c.name; });

  /* ---------- хранение корзины (без падений в приватном режиме) ---------- */
  var mem = {};
  function load(k, d) { try { var v = localStorage.getItem(k); return v ? JSON.parse(v) : d; } catch (e) { return mem[k] || d; } }
  function save(k, v) { mem[k] = v; try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  var cart = load('ep_cart', {});
  /* убираем из корзины товары, которых больше нет в ассортименте */
  Object.keys(cart).forEach(function (k) { var p = byId[k.split('|')[0]]; if (!p || p.soldOut) delete cart[k]; });
  var zone = load('ep_zone', 'jub');

  /* ключ строки корзины: id или id|номер сорта */
  function keyOf(id, v) { return v == null ? id : id + '|' + v; }
  function parseKey(k) { var a = k.split('|'); return { p: byId[a[0]], v: a[1] == null ? null : +a[1] }; }
  /* единицы: кг, шт, пучок, упаковка */
  var U_SHORT = { 'шт': 'шт', 'пучок': 'пуч.', 'уп': 'уп.' }, U_ONE = { 'шт': 'шт', 'пучок': 'пучок', 'уп': 'уп.' };
  function fmtQty(p, q) { return p.unit === 'kg' ? String(q).replace('.', ',') + ' кг' : q + ' ' + U_SHORT[p.u || 'шт']; }
  function oneLbl(p) { return p.unit === 'kg' ? '0,5 кг' : '1 ' + U_ONE[p.u || 'шт']; }
  function rub(n) { return Math.round(n).toLocaleString('ru-RU').replace(/\s/g, ' ') + ' ₽'; }
  function unitLbl(p) { return p.unit === 'kg' ? '/кг' : '/' + U_ONE[p.u || 'шт']; }
  /* временная заглушка вместо фото: значок на плашке цвета раздела */
  var ICO_CAT = { fruits: 'apple', citrus: 'lemon-2', grapes: 'cherry', veg: 'salad', roots: 'carrot', greens: 'leaf' };
  var ICO_ID = [[/^pomidor/, 'cherry'], [/^perec|^baklazhan/, 'pepper'], [/^kabachok|^tykva|^dynya/, 'melon'], [/^chesnok|^luk-(yalta|krasny|repchaty)/, 'seeding'],
    [/^limon|^laim/, 'lemon'], [/^salat/, 'salad'], [/^zelen|^bazilik|^luk-zel|^ukrop|^petrushka|^kinza|^rukkola|^shpinat|^lavrovy/, 'plant-2'], [/^shampinony|^veshenka/, 'mushroom']];
  function icoOf(p) { for (var i = 0; i < ICO_ID.length; i++) if (ICO_ID[i][0].test(p.id)) return ICO_ID[i][1]; return ICO_CAT[p.cat] || 'basket'; }
  // Настоящие фото товаров: img/t/<id>.jpg (квадрат 800 px). У кого фото нет — значок-заглушка.
  function attr(s) { return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'); } // кавычки в названии товара не ломают подпись к фото
  function pic(p, cls) {
    if (p.photo) return '<span class="ph-ico ph-photo' + (cls ? ' ' + cls : '') + '"><img src="' + p.photo + '?v=4" alt="' + attr(p.name) + '" width="800" height="800" loading="lazy" decoding="async"></span>';
    return '<span class="ph-ico ph-' + p.cat + (cls ? ' ' + cls : '') + '" role="img" aria-label="' + attr(p.name) + '"><i class="ti ti-' + icoOf(p) + '"></i></span>';
  }
  function lineName(p, v) { return p.name + (v != null ? ', ' + p.variants[v].toLowerCase() : ''); }

  function totals() {
    var sum = 0, count = 0, kg = 0;
    Object.keys(cart).forEach(function (k) {
      var x = parseKey(k), q = cart[k]; if (!x.p) return;
      sum += x.p.price * q; count++;
      if (x.p.unit === 'kg') kg += q;
    });
    var del = count ? (sum >= FREE_FROM ? 0 : ZONES[zone].price) : 0;
    /* минимальный заказ — DLV.min за товары, любые: весовые и штучные */
    return { sum: sum, count: count, kg: kg, okMin: sum >= DLV.min, min: DLV.min, del: del, total: sum + del };
  }
  function setQty(k, q) {
    var p = parseKey(k).p;
    if (q <= 0) delete cart[k]; else cart[k] = p.unit === 'kg' ? Math.round(q * 2) / 2 : Math.round(q);
    save('ep_cart', cart); refresh();
  }
  function add(id, v, q) {
    var p = byId[id], k = keyOf(id, v);
    if (!p || p.soldOut) return;
    var start = q || (p.unit === 'kg' ? .5 : 1);
    setQty(k, (cart[k] || 0) + (cart[k] ? (p.unit === 'kg' ? .5 : 1) : start));
    toast('Добавили: ' + lineName(p, v) + ' — ' + fmtQty(p, cart[k]));
    goal('v_korzinu');
    var c = document.querySelector('.cart-btn .cnt'); if (c) { c.classList.add('bump'); setTimeout(function () { c.classList.remove('bump'); }, 250); }
  }
  function inc(k, dir) { var p = parseKey(k).p, st = p.unit === 'kg' ? .5 : 1; setQty(k, (cart[k] || 0) + dir * st); }

  /* ---------- уведомление ---------- */
  var tEl, tTimer;
  /* link: false — без ссылки; { label, fn, icon } — кнопка действия (например, «Вернуть») */
  function toast(msg, link) {
    if (!tEl) { tEl = document.createElement('div'); tEl.className = 'toast'; tEl.setAttribute('role', 'status'); document.body.appendChild(tEl); }
    var act = link && typeof link === 'object';
    tEl.innerHTML = '<i class="ti ti-' + (act && link.icon ? link.icon : 'circle-check') + '"></i><span></span>' +
      (act ? '<button type="button" class="toast-act"><i class="ti ti-arrow-back-up"></i>' + link.label + '</button>' : link === false ? '' : '<a href="cart.html">В корзину</a>');
    tEl.querySelector('span').textContent = msg;
    if (act) tEl.querySelector('.toast-act').onclick = function () { tEl.classList.remove('show'); clearTimeout(tTimer); link.fn(); };
    requestAnimationFrame(function () { tEl.classList.add('show'); });
    clearTimeout(tTimer); tTimer = setTimeout(function () { tEl.classList.remove('show'); }, act ? 6000 : 2600);
  }
  /* удалить строку корзины с возможностью вернуть её на то же место */
  function remove(k) {
    var keys = Object.keys(cart), pos = keys.indexOf(k), q = cart[k], x = parseKey(k); if (pos < 0) return;
    setQty(k, 0);
    toast('Удалили: ' + lineName(x.p, x.v) + ' — ' + fmtQty(x.p, q), { label: 'Вернуть', icon: 'trash', fn: function () {
      var n = {}, ks = Object.keys(cart); ks.splice(Math.min(pos, ks.length), 0, k);
      ks.forEach(function (key) { n[key] = key === k ? (cart[k] || 0) + q : cart[key]; });
      cart = n; save('ep_cart', cart); refresh();
    } });
  }
  function clearAll(undo) {
    var was = cart; cart = {}; save('ep_cart', cart); refresh();
    if (undo && Object.keys(was).length) toast('Корзина очищена', { label: 'Вернуть', icon: 'trash', fn: function () { Object.keys(cart).forEach(function (k) { was[k] = (was[k] || 0) + cart[k]; }); cart = was; save('ep_cart', cart); refresh(); } });
  }
  window.demo = function (what) { toast((what || 'Эта функция') + ' — в прототипе не подключено', false); return false; };

  /* ---------- шапка и подвал ---------- */
  var page = document.body.dataset.page || '';
  function header() {
    var nav = [['catalog.html', 'Каталог', 'catalog'], ['delivery.html', 'Доставка и оплата', 'delivery'], ['index.html#how', 'Как заказать', 'how'], ['index.html#about', 'О нас', 'about'], ['index.html#faq', 'Вопросы', 'faq']];
    var links = nav.map(function (n) { return '<a href="' + n[0] + '"' + (n[2] === page ? ' class="on"' : '') + '>' + n[1] + '</a>'; }).join('');
    var h = document.createElement('div');
    h.innerHTML =
      '<header class="hdr"><div class="wrap">' +
      '<a class="logo logo-img" href="index.html" aria-label="есть привезём — на главную"><img src="img/logo.svg?v=3" alt="есть привезём" width="277" height="81"></a>' +
      '<nav class="nav" aria-label="Главное меню">' + links + '</nav>' +
      '<div class="hdr-right">' +
      '<a class="hdr-phone" href="' + PHONE_HREF + '">' + PHONE + '<small>ежедневно ' + OPEN + '–' + CLOSE + '</small></a>' +
      '<a class="cart-btn" href="cart.html" aria-label="Корзина"><i class="ti ti-shopping-bag"></i><span class="lbl">Корзина</span><span class="cnt">0</span></a>' +
      '<button class="icon-btn burger" aria-label="Меню" aria-expanded="false"><i class="ti ti-menu-2"></i></button>' +
      '</div></div></header>' +
      '<nav class="mnav" aria-label="Мобильное меню">' + links + '<a href="' + PHONE_HREF + '">' + PHONE + '</a><a class="btn btn-terra" href="catalog.html">Выбрать продукты</a></nav>';
    while (h.firstChild) document.body.insertBefore(h.lastChild, document.body.firstChild);
    var b = document.querySelector('.burger'), m = document.querySelector('.mnav');
    b.addEventListener('click', function () { var o = m.classList.toggle('open'); b.setAttribute('aria-expanded', o); b.innerHTML = '<i class="ti ti-' + (o ? 'x' : 'menu-2') + '"></i>'; document.body.style.overflow = o ? 'hidden' : ''; });
    m.addEventListener('click', function (e) { if (e.target.tagName === 'A') { m.classList.remove('open'); document.body.style.overflow = ''; } });
    var hdr = document.querySelector('.hdr');
    window.addEventListener('scroll', function () { hdr.classList.toggle('scrolled', scrollY > 20); }, { passive: true });
  }
  function footer() {
    var f = document.createElement('footer'); f.className = 'ftr';
    /* подвал по макету Figma (13.12.2026): логотип, 2 колонки ссылок, контакты; тёмная полоса — копирайт и реквизиты слева, автор справа */
    f.className = 'ftr ftr2';
    f.innerHTML = '<div class="wrap"><div class="ftr-grid">' +
      '<div class="ftr-brand"><a class="ftr-logo" href="index.html" aria-label="есть привезём — на главную"><img src="img/logo-ftr.svg?v=1" alt="есть привезём" width="208" height="60" loading="lazy"></a><p>' + T('Овощи и фрукты с рынка') + ' <br>' + T('с доставкой по Саратову') + '</p></div>' +
      '<div class="ftr-col"><h4>Покупателям</h4><ul><li><a href="catalog.html">Каталог</a></li><li><a href="delivery.html">Доставка и оплата</a></li><li><a href="index.html#how">Как заказать</a></li><li><a href="index.html#about">О нас</a></li></ul></div>' +
      '<div class="ftr-col"><h4><a href="docs.html">Документы</a></h4><ul><li><a href="oferta.html">Публичная оферта</a></li><li><a href="policy.html">Политика <span class="l2">конфиденциальности</span></a></li><li><a href="soglasie.html">Согласие <span class="l2">на&nbsp;обработку данных</span></a></li></ul></div>' +
      '<div class="ftr-contacts"><a class="ftr-phone" href="' + PHONE_HREF + '" aria-label="Позвонить: ' + PHONE + '"><img src="img/d/i-phone.svg" alt="" width="24" height="24">' + PHONE.replace('-', ' ').replace('-', ' ') + '</a>' +
      /* 15.12.2026: вместо Telegram — почта магазина */
      '<a href="mailto:estprivezem@yandex.ru" aria-label="Написать на почту estprivezem@yandex.ru"><img src="img/d/i-mail.svg" alt="" width="24" height="24">estprivezem@yandex.ru</a>' +
      '<a href="https://max.ru/u/f9LHodD0cOIJTFnWbd7SIg2j_UZ2tb7-9BOVOWT37tdPm3bSm43W_0sk2X4" target="_blank" rel="noopener" aria-label="Написать нам в Max"><img src="img/d/i-max.svg?v=2" alt="" width="24" height="24">Написать в Max</a>' +
      '<span><img src="img/d/i-clock.svg" alt="" width="24" height="24">' + '<span>' + T('Работаем ежедневно') + ' <br>' + T('с ' + OPEN + ' до ' + CLOSE) + '</span></span></div>' +
      '</div></div><div class="ftr-bottom"><div class="wrap"><p>' + T('© 2026 есть привезём. Доставка овощей и фруктов по Саратову') + '<br>ИП Мессауди Аднан · ИНН&nbsp;771399001310 · ОГРНИП&nbsp;325645700062769</p>' +
      '<p class="ftr-author">' + T('Дизайн и концепция: Демина Галина') + '<br>' + T('Разработка сайтов для малого бизнеса') + ' | <a href="https://max.ru/u/f9LHodD0cOKa2oZi3aFarRpERZUPLZE7DoZc4hu9olXZsDVdNzn-KZkjNz0" target="_blank" rel="noopener" aria-label="Связаться с Галиной Деминой, разработчиком сайта">Связаться</a></p></div></div>';
    document.body.appendChild(f);
  }
  function refresh() {
    var t = totals(), b = document.querySelector('.cart-btn');
    if (b) { b.querySelector('.cnt').textContent = t.count; b.querySelector('.lbl').textContent = t.count ? rub(t.sum) : 'Корзина'; }
    document.querySelectorAll('[data-buy]').forEach(renderBuy);
    if (window.onCart) window.onCart(t);
  }

  /* ---------- кнопка «в корзину» / шаговый счётчик ---------- */
  function renderBuy(el) {
    var id = el.dataset.buy, p = byId[id], v = el.dataset.v === undefined || el.dataset.v === '' ? null : +el.dataset.v, k = keyOf(id, v), q = cart[k];
    if (p && p.soldOut) { el.innerHTML = '<span class="add sold">Нет в наличии</span>'; return; }
    el.innerHTML = q
      ? '<div class="step' + (el.dataset.light ? ' light' : '') + '"><button aria-label="Меньше" data-inc="-1"><i class="ti ti-minus"></i></button><output>' + fmtQty(p, q) + '</output><button aria-label="Больше" data-inc="1"><i class="ti ti-plus"></i></button></div>'
      : '<button class="add" data-add><i class="ti ti-plus"></i>' + oneLbl(p) + '</button>';
  }
  document.addEventListener('click', function (e) {
    var w = e.target.closest('[data-buy]'); if (!w) return;
    var id = w.dataset.buy, v = w.dataset.v === undefined || w.dataset.v === '' ? null : +w.dataset.v, k = keyOf(id, v);
    if (e.target.closest('[data-add]')) add(id, v);
    var i = e.target.closest('[data-inc]'); if (i) inc(k, +i.dataset.inc);
  });
  /* выбор сорта на карточке */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.var'); if (!b) return;
    var box = b.closest('.card,.pp-info'); box.querySelectorAll('.var').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b); });
    box.querySelectorAll('[data-buy]').forEach(function (w) { w.dataset.v = b.dataset.v; renderBuy(w); });
    if (window.onVar) window.onVar(+b.dataset.v);
  });

  function card(p) {
    var badges = (p.local ? '<span class="badge badge-local"><i class="ti ti-plant-2"></i>Местное</span>' : '') + (p.tag ? '<span class="badge badge-tag">' + p.tag + '</span>' : '');
    var vars = p.variants ? '<div class="vars" role="group" aria-label="Сорт">' + p.variants.map(function (v, i) { return '<button class="var' + (i ? '' : ' on') + '" data-v="' + i + '" aria-pressed="' + !i + '">' + v + '</button>'; }).join('') + '</div>' : '';
    return '<article class="card' + (p.soldOut ? ' is-sold' : '') + '"><a class="pic" href="product.html?id=' + p.id + '">' + pic(p) + '<span class="badges">' + badges + '</span></a>' +
      '<div class="body"><h3 class="name"><a href="product.html?id=' + p.id + '">' + T(p.name) + '</a></h3><div class="sub">' + (p.sub ? T(p.sub) : '&nbsp;') + '</div>' + vars + '</div>' +
      '<div class="foot"><span class="price">' + p.price + '&nbsp;₽<small>' + unitLbl(p) + '</small></span><div data-buy="' + p.id + '"' + (p.variants ? ' data-v="0"' : '') + '></div></div></article>';
  }

  /* ---------- появление при прокрутке, с запасным вариантом ---------- */
  function reveal() {
    var els = document.querySelectorAll('.rv');
    if (!('IntersectionObserver' in window)) { els.forEach(function (e) { e.classList.add('in'); }); return; }
    var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } }); }, { rootMargin: '0px 0px -8% 0px' });
    els.forEach(function (e) { io.observe(e); });
    setTimeout(function () { els.forEach(function (e) { e.classList.add('in'); }); }, 2500);
  }

  /* ---------- 21.12.2026: Яндекс Метрика — цели и плашка про cookie ---------- */
  var YM = 115245971;
  function goal(name, params) { try { if (window.ym) ym(YM, 'reachGoal', name, params); } catch (e) {} }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]'); if (!a) return;
    var h = a.getAttribute('href') || '';
    if (h.indexOf('tel:') === 0) goal('zvonok'); else if (/^https?:\/\/max\.ru\//.test(h)) goal('max');
  });
  function cookieNote() {
    if (load('ep_cookie', 0)) return;
    var d = document.createElement('div');
    d.className = 'cookie'; d.setAttribute('role', 'region'); d.setAttribute('aria-label', 'Уведомление о cookie');
    d.innerHTML = '<p>' + T('Сайт использует cookie и Яндекс Метрику, чтобы считать посещения и делать магазин удобнее.') + ' <a href="policy.html#metrika">Подробнее</a></p>' +
      '<button type="button" class="btn btn-green">Понятно</button>';
    d.querySelector('button').onclick = function () { save('ep_cookie', 1); d.classList.remove('show'); setTimeout(function () { d.remove(); }, 300); };
    document.body.appendChild(d);
    requestAnimationFrame(function () { requestAnimationFrame(function () { d.classList.add('show'); }); });
  }

  window.EP = { DLV: DLV, dlvText: dlvText, rubNb: rubNb, S: S, byId: byId, catName: catName, cart: function () { return cart; }, totals: totals, setQty: setQty, inc: inc, add: add, keyOf: keyOf, parseKey: parseKey,
    fmtQty: fmtQty, oneLbl: oneLbl, pic: pic, rub: rub, unitLbl: unitLbl, lineName: lineName, card: card, renderBuy: renderBuy, toast: toast, refresh: refresh, T: T, ZONES: ZONES, FREE_FROM: FREE_FROM,
    zone: function (z) { if (z) { zone = z; save('ep_zone', z); refresh(); } return zone; }, clear: clearAll, remove: remove, PHONE: PHONE, PHONE_HREF: PHONE_HREF, goal: goal };

  header(); footer();
  /* ---------- крестик в строке поиска: быстро стереть запрос ---------- */
  function searchClear() {
    document.querySelectorAll('.search input[type="search"]').forEach(function (inp) {
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'q-clear'; b.setAttribute('aria-label', 'Очистить поиск'); b.innerHTML = '<i class="ti ti-x"></i>';
      inp.insertAdjacentElement('afterend', b);
      function sync() { b.hidden = !inp.value; }
      inp.addEventListener('input', sync); sync();
      b.addEventListener('click', function () { inp.value = ''; inp.dispatchEvent(new Event('input', { bubbles: true })); inp.focus(); });
    });
  }

  document.addEventListener('DOMContentLoaded', function () { fillDlv(); if (window.init) window.init(); searchClear(); refresh(); reveal(); cookieNote(); });
})();
