/* Общий скрипт прототипа phototvis */
(function () {
  document.documentElement.classList.add("js");
  var T = window.typo || function (s) { return s; };
  var S = window.SITE;
  var page = document.body.dataset.page;
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]; }); }

  /* ---------- шапка, меню, подвал ---------- */
  var navItems = [["portfolio.html", "Портфолио", "portfolio"], ["index.html#projects", "Фотопроекты", "projects"], ["index.html#places", "Студии", "places"], ["index.html#prices", "Цены", "prices"], ["guide.html", "Гайд к съёмке", "guide"]];
  var hdr = $("#hdr");
  if (hdr) {
    hdr.innerHTML =
      '<div class="wrap">' +
      '<a class="logo" href="index.html" aria-label="phototvis — на главную"><b>Виктория Багдасарова</b></a>' +
      '<nav class="nav" aria-label="Разделы">' + navItems.map(function (n) {
        return '<a href="' + n[0] + '"' + (page === n[2] ? ' aria-current="page"' : "") + ">" + n[1] + "</a>";
      }).join("") + "</nav>" +
      '<div class="hdr-cta">' +
      '<a class="icon-btn" href="' + S.tg + '" target="_blank" rel="noopener" aria-label="Написать в Telegram"><i class="ti ti-brand-telegram"></i></a>' +
      '<a class="btn btn-main" href="' + S.direct + '" target="_blank" rel="noopener"><i class="ti ti-brand-instagram"></i>Написать в директ</a>' +
      '<button class="icon-btn burger" aria-label="Открыть меню" aria-expanded="false" aria-controls="mnav"><i class="ti ti-menu-2"></i></button>' +
      "</div></div>";
    var mnav = document.createElement("div");
    mnav.className = "mnav"; mnav.id = "mnav";
    mnav.innerHTML = navItems.map(function (n) { return '<a class="ml" href="' + n[0] + '">' + n[1] + "</a>"; }).join("") +
      '<a class="btn btn-main" href="' + S.direct + '" target="_blank" rel="noopener"><i class="ti ti-brand-instagram"></i>Написать в директ</a>' +
      '<a class="btn btn-line" href="' + S.tg + '" target="_blank" rel="noopener"><i class="ti ti-brand-telegram"></i>Написать в Telegram</a>';
    hdr.after(mnav);
    var burger = $(".burger", hdr);
    function setMenu(open) {
      mnav.classList.toggle("open", open);
      burger.setAttribute("aria-expanded", open);
      burger.setAttribute("aria-label", open ? "Закрыть меню" : "Открыть меню");
      burger.innerHTML = '<i class="ti ti-' + (open ? "x" : "menu-2") + '"></i>';
      document.body.style.overflow = open ? "hidden" : "";
    }
    burger.addEventListener("click", function () { setMenu(!mnav.classList.contains("open")); });
    $$("a", mnav).forEach(function (a) { a.addEventListener("click", function () { setMenu(false); }); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") setMenu(false); });
    window.addEventListener("scroll", function () { hdr.classList.toggle("small", window.scrollY > 40); }, { passive: true });
  }

  var ftr = $("#ftr");
  if (ftr) {
    ftr.innerHTML =
      '<div class="wrap"><div class="ftr-grid">' +
      '<div><a class="logo" href="index.html"><b>phototvis</b></a><p style="margin-top:16px">' + T("Виктория Багдасарова — контент-фотограф в Саратове. Street, студийные фотодни, контент для экспертов, love story и семейные съёмки.") + "</p>" +
      '<div class="need"><i class="ti ti-pencil"></i><span><b>Нужно от вас:</b> ' + T("телефон или почта для связи и данные для подвала (самозанятость или ИП) — по желанию.") + "</span></div></div>" +
      "<div><h4>Связаться</h4><ul>" +
      '<li><a href="' + S.direct + '" target="_blank" rel="noopener">Директ Instagram</a></li>' +
      '<li><a href="' + S.insta + '" target="_blank" rel="noopener">@phototvis</a></li>' +
      '<li><a href="' + S.tg + '" target="_blank" rel="noopener">Telegram @victoriavis007</a></li></ul></div>' +
      "<div><h4>Сайт</h4><ul>" + navItems.map(function (n) { return '<li><a href="' + n[0] + '">' + n[1] + "</a></li>"; }).join("") + "</ul></div>" +
      "<div><h4>Съёмки</h4><ul>" + window.GENRES.map(function (g) { return '<li><a href="portfolio.html?g=' + g.id + '">' + g.name + "</a></li>"; }).join("") + "</ul></div>" +
      "</div>" +
      '<div class="ftr-bottom"><span>© 2026 phototvis. Фото — собственность автора и героев съёмок.</span><span>' + T("Прототип подготовила Демина Галина. Разработка сайтов для малого бизнеса") + "</span></div></div>";
  }

  /* мобильная панель */
  var mbar = document.createElement("div");
  mbar.className = "mbar";
  mbar.innerHTML = '<a class="btn btn-main" href="' + S.direct + '" target="_blank" rel="noopener"><i class="ti ti-brand-instagram"></i>Написать в директ</a>' +
    '<a class="icon-btn" href="' + S.tg + '" target="_blank" rel="noopener" aria-label="Написать в Telegram"><i class="ti ti-brand-telegram"></i></a>';
  document.body.appendChild(mbar);
  window.addEventListener("scroll", function () {
    var nearEnd = (window.innerHeight + window.scrollY) > document.body.scrollHeight - 700;
    mbar.classList.toggle("on", window.scrollY > 500 && !nearEnd);
  }, { passive: true });

  /* тост */
  var toast = document.createElement("div");
  toast.className = "toast"; toast.setAttribute("role", "status");
  document.body.appendChild(toast);
  var tt;
  window.showToast = function (msg) {
    toast.textContent = T(msg); toast.classList.add("on");
    clearTimeout(tt); tt = setTimeout(function () { toast.classList.remove("on"); }, 2800);
  };
  document.addEventListener("click", function (e) {
    var a = e.target.closest("[data-demo]");
    if (a) { e.preventDefault(); window.showToast(a.dataset.demo || "В прототипе это не подключено"); }
  });

  /* ---------- заглушка фото ---------- */
  function ph(caption, cls, icon) {
    return '<div class="ph ' + (cls || "") + '"><i class="ti ti-' + (icon || "camera") + '"></i><small><b>Нужен кадр</b>' + esc(T(caption)) + "</small></div>";
  }
  window.ph = ph;
  var genreName = {}; window.GENRES.forEach(function (g) { genreName[g.id] = g.name; });
  var tones = ["", "light", "", "red", "light", ""];

  /* ---------- главная: счётчики направлений ---------- */
  $$("[data-gcount]").forEach(function (el) {
    var n = window.SHOOTS.filter(function (s) { return s.genre === el.dataset.gcount; }).length;
    el.textContent = n + " " + (n === 1 ? "съёмка" : n < 5 ? "съёмки" : "съёмок");
  });

  /* отзывы */
  var revBox = $("#revs");
  if (revBox) {
    revBox.innerHTML = window.REVIEWS.slice(0, 3).map(function (r) {
      return '<figure class="rev rv"><q>' + esc(T(r.text)) + '</q><figcaption class="who"><span class="av">' + r.name[0] + "</span><div><b>" + r.name + "</b><span>отзыв на&nbsp;phototvis.ru</span></div></figcaption></figure>";
    }).join("");
  }

  /* цены */
  var pBox = $("#prices-grid");
  if (pBox) {
    pBox.innerHTML = window.PRICES.map(function (p) {
      return '<article class="pcard rv' + (p.hl ? " hl" : "") + '">' + (p.hl ? '<span class="ptag">с концепцией ленты</span>' : "") +
        "<h3>" + esc(T(p.name)) + '</h3><div class="who muted">' + esc(T(p.who)) + "</div>" +
        '<div class="pp">' + T(p.price) + '</div><div class="pu muted">' + T("за съёмку · длительность уточняется") + "</div>" +
        "<ul><li>" + esc(T(p.retouch)) + "</li>" + p.extra.map(function (x) { return "<li>" + esc(T(x)) + "</li>"; }).join("") +
        "</ul>" +
        '<a class="btn ' + (p.hl ? "btn-main" : "btn-line") + '" href="#book" data-format="' + esc(p.name) + '">Забронировать дату</a></article>';
    }).join("");
    $$("[data-format]", pBox).forEach(function (a) {
      a.addEventListener("click", function () {
        var sel = $("#f-format"); if (sel) sel.value = a.dataset.format;
      });
    });
  }
  var cBox = $("#common-inline");
  if (cBox) cBox.textContent = T("Плюс " + window.PRICE_COMMON.join(", ") + ".");

  /* фотопроекты */
  var prBox = $("#projects-list");
  if (prBox) {
    prBox.innerHTML = window.PROJECTS.map(function (p, i) {
      var past = p.status === "past";
      var badge = past ? '<span class="badge past">прошёл</span>' : p.demo ? '<span class="badge demo">пример анонса</span>' : '<span class="badge">запись открыта</span>';
      var msg = encodeURIComponent("Хочу на фотопроект: " + p.title);
      var btn = past
        ? '<a class="btn btn-line" href="' + p.link + '">Как это было</a>'
        : '<a class="btn btn-main" href="' + S.tg + "?text=" + msg + '" target="_blank" rel="noopener"><i class="ti ti-brand-telegram"></i>Записаться на проект</a>';
      return '<article class="proj rv">' + ph(past ? "общий кадр сета NEW YEAR PROJECT" : "обложка проекта: настроение и образ", ["red", "", "light"][i % 3]) +
        '<div class="proj-body"><div class="proj-top">' + badge + '<span class="proj-date">' + esc(T(p.date)) + "</span></div>" +
        "<h3>" + esc(T(p.title)) + "</h3><p>" + esc(T(p.idea)) + "</p>" +
        "<ul>" + p.incl.map(function (x) { return "<li>" + esc(T(x)) + "</li>"; }).join("") + "</ul>" +
        (past ? "" : '<div class="proj-meta"><span>' + esc(T(p.price)) + "</span><span>" + esc(T(p.seats)) + "</span></div>") +
        btn + "</div></article>";
    }).join("");
  }

  /* студии и локации */
  var plBox = $("#places-list");
  if (plBox) {
    var plTabs = $("#places-tabs");
    var drawPlaces = function (t) {
      $$(".tab", plTabs).forEach(function (b) { b.setAttribute("aria-pressed", b.dataset.t === t); });
      plBox.innerHTML = window.LOCATIONS.filter(function (l) { return t === "all" || l.type === t; }).map(function (l, i) {
        return '<article class="place">' + ph(l.type === "studio" ? "интерьер: " + l.name : "кадр на локации: " + l.name, ["light", "", "red", "light"][i % 4], l.icon) +
          '<div class="place-body"><span class="place-type"><i class="ti ti-' + (l.type === "studio" ? "home" : "map-pin") + '"></i>' + (l.type === "studio" ? "студия" : "город") + "</span>" +
          "<h3>" + esc(T(l.name)) + '</h3><span class="fits">' + esc(T("Для чего: " + l.fits)) + "</span><p>" + esc(T(l.note)) + "</p>" +
          (l.need ? '<span class="need-inline">' + esc(T("Нужно от вас: " + l.need)) + "</span>" : "") + "</div></article>";
      }).join("");
    };
    plTabs.addEventListener("click", function (e) { var b = e.target.closest(".tab"); if (b) drawPlaces(b.dataset.t); });
    drawPlaces("all");
  }

  /* команда */
  var tmBox = $("#team");
  if (tmBox) tmBox.innerHTML = window.TEAM.map(function (t) { return "<li><b>" + t[0] + "</b>" + t[1] + "</li>"; }).join("");

  var fBox = $("#faq");
  if (fBox) fBox.innerHTML = window.FAQ.map(function (q, i) {
    return "<details" + (i === 0 ? " open" : "") + "><summary>" + esc(T(q[0])) + "</summary><p>" + T(q[1]) + "</p></details>";
  }).join("");

  /* ---------- портфолио ---------- */
  var grid = $("#grid");
  if (grid) {
    var tabs = $("#tabs"), q = $("#q"), cnt = $("#cnt"), reset = $("#reset");
    var params = new URLSearchParams(location.search);
    var state = { g: params.get("g") || "all", q: "" };
    tabs.innerHTML = [{ id: "all", name: "Все" }].concat(window.GENRES).map(function (g) {
      var n = g.id === "all" ? window.SHOOTS.length : window.SHOOTS.filter(function (s) { return s.genre === g.id; }).length;
      return '<button class="tab" type="button" data-g="' + g.id + '">' + g.name + "<sup>" + n + "</sup></button>";
    }).join("");
    function render() {
      $$(".tab", tabs).forEach(function (b) { b.setAttribute("aria-pressed", b.dataset.g === state.g); });
      var term = state.q.trim().toLowerCase();
      var list = window.SHOOTS.filter(function (s) {
        if (state.g !== "all" && s.genre !== state.g) return false;
        if (!term) return true;
        return (s.title + " " + s.lead + " " + s.place + " " + s.format + " " + genreName[s.genre]).toLowerCase().indexOf(term) >= 0;
      });
      cnt.textContent = "Найдено: " + list.length;
      reset.hidden = state.g === "all" && !term;
      if (!list.length) {
        grid.innerHTML = '<div class="empty" style="grid-column:1/-1"><i class="ti ti-camera-off"></i><h3>Таких съёмок пока нет</h3><p class="muted" style="margin:0 auto 20px">' +
          T("Попробуйте другое слово — например, «street», «студия» или «семья». Или напишите мне — расскажу, как снять именно вашу идею.") +
          '</p><button class="btn btn-line" type="button" id="reset2">Показать все съёмки</button></div>';
        $("#reset2").addEventListener("click", clear);
        return;
      }
      grid.innerHTML = list.map(function (s, i) {
        var ratio = i % 3 === 1 ? "r34" : "";
        return '<a class="shcard" href="shoot.html?id=' + s.id + '">' + ph(s.frames[0], tones[i % tones.length] + " " + ratio) +
          '<div class="meta"><span>' + genreName[s.genre] + "</span><span>·</span><span" + (s.demo ? ' class="demo"' : "") + ">" + (s.demo ? "для примера" : s.date) + "</span></div>" +
          "<h3>" + esc(T(s.title)) + "</h3><p>" + esc(T(s.lead)) + "</p></a>";
      }).join("");
    }
    function clear() { state.g = "all"; state.q = ""; q.value = ""; history.replaceState(null, "", "portfolio.html"); render(); }
    tabs.addEventListener("click", function (e) {
      var b = e.target.closest(".tab"); if (!b) return;
      state.g = b.dataset.g;
      history.replaceState(null, "", state.g === "all" ? "portfolio.html" : "portfolio.html?g=" + state.g);
      render();
    });
    q.addEventListener("input", function () { state.q = q.value; render(); });
    reset.addEventListener("click", clear);
    render();
  }

  /* ---------- съёмка ---------- */
  var sh = $("#shoot");
  if (sh) {
    var id = new URLSearchParams(location.search).get("id");
    var s = window.SHOOTS.filter(function (x) { return x.id === id; })[0] || window.SHOOTS[0];
    document.title = s.title + " — Виктория Багдасарова, фотограф в Саратове";
    $("#crumb-g").textContent = genreName[s.genre];
    $("#crumb-g").href = "portfolio.html?g=" + s.genre;
    $("#crumb-t").textContent = T(s.title);
    var price = window.PRICES.filter(function (p) { return p.name === s.format; })[0];
    sh.innerHTML =
      '<div class="gal"><div class="gal-main" id="gmain">' + ph(s.frames[0], "") + "</div>" +
      '<div class="thumbs" role="tablist" aria-label="Кадры съёмки">' + s.frames.map(function (f, i) {
        return '<button type="button" data-i="' + i + '" aria-label="Кадр ' + (i + 1) + ": " + esc(f) + '"' + (i === 0 ? ' aria-current="true"' : "") + ">" + ph(f, tones[(i + 1) % tones.length]) + "</button>";
      }).join("") + "</div>" +
      (s.demo ? '<div class="need" style="margin-top:20px"><i class="ti ti-photo-plus"></i><span><b>Нужно от вас:</b> ' + T("реальная съёмка этого направления — 6–10 кадров и пара слов о героях. Сейчас карточка собрана для примера по источнику: " + s.source + ".") + "</span></div>" : "") +
      "</div>" +
      '<aside class="side"><div class="kicker"><b>' + (s.demo ? "пример" : s.date) + "</b>" + genreName[s.genre] + "</div>" +
      "<h1>" + esc(T(s.title)) + '</h1><p class="lead">' + esc(T(s.lead)) + "</p>" +
      (s.quote ? '<blockquote class="pull">«' + esc(T(s.quote)) + "»</blockquote>" : "") +
      '<table class="spec"><tr><th>Формат</th><td>' + esc(T(s.format)) + "</td></tr>" +
      "<tr><th>Где снимали</th><td>" + esc(T(s.place)) + "</td></tr>" +
      (price ? "<tr><th>Стоимость формата</th><td>" + T(price.price) + "<br><span class=\"muted\">" + esc(T(price.retouch)) + "</span></td></tr>" : "") +
      "<tr><th>Команда</th><td>" + s.team.map(function (t) { return t[0] + " — " + t[1]; }).join("<br>") + "</td></tr></table>" +
      '<div class="btn-row"><a class="btn btn-main" href="' + S.direct + '" target="_blank" rel="noopener"><i class="ti ti-brand-instagram"></i>Хочу так же</a>' +
      '<a class="btn btn-line" href="index.html#prices">Все цены</a></div>' +
      '<p class="btn-note">' + T("Напишите в директ — отвечу и предложу свободные даты.") + "</p>" +
      '<p class="src">Источник: <a href="' + s.url + '" target="_blank" rel="noopener">' + esc(s.source) + "</a></p></aside>";
    $$(".thumbs button", sh).forEach(function (b) {
      b.addEventListener("click", function () {
        $$(".thumbs button", sh).forEach(function (x) { x.removeAttribute("aria-current"); });
        b.setAttribute("aria-current", "true");
        var i = +b.dataset.i;
        $("#gmain").innerHTML = ph(s.frames[i], tones[(i + 1) % tones.length]);
      });
    });
    var more = window.SHOOTS.filter(function (x) { return x.genre === s.genre && x.id !== s.id; }).concat(window.SHOOTS.filter(function (x) { return x.genre !== s.genre; })).slice(0, 3);
    $("#more").innerHTML = more.map(function (m, i) {
      return '<a class="shcard" href="shoot.html?id=' + m.id + '">' + ph(m.frames[0], tones[i + 1]) + '<div class="meta"><span>' + genreName[m.genre] + '</span><span>·</span><span' + (m.demo ? ' class="demo"' : "") + ">" + (m.demo ? "для примера" : m.date) + "</span></div><h3>" + esc(T(m.title)) + "</h3></a>";
    }).join("");
  }

  /* ---------- гайд: чек-лист и оглавление ---------- */
  var bag = $("#bag");
  if (bag) {
    var key = "phototvis-bag";
    var saved = JSON.parse(localStorage.getItem(key) || "[]");
    var boxes = $$("input", bag);
    function upd() {
      var on = boxes.filter(function (b) { return b.checked; }).length;
      $("#bag-count").textContent = on === boxes.length ? "Всё собрано — до встречи на съёмке!" : "Собрано " + on + " из " + boxes.length;
    }
    boxes.forEach(function (b, i) {
      b.checked = saved.indexOf(i) >= 0;
      b.addEventListener("change", function () {
        localStorage.setItem(key, JSON.stringify(boxes.map(function (x, j) { return x.checked ? j : -1; }).filter(function (j) { return j >= 0; })));
        upd();
      });
    });
    upd();
  }
  var toc = $$(".toc a");
  if (toc.length && "IntersectionObserver" in window) {
    var io2 = new IntersectionObserver(function (es) {
      es.forEach(function (e) {
        if (e.isIntersecting) toc.forEach(function (a) { a.classList.toggle("on", a.getAttribute("href") === "#" + e.target.id); });
      });
    }, { rootMargin: "-30% 0px -60% 0px" });
    $$(".art-body h2[id]").forEach(function (h) { io2.observe(h); });
  }

  /* ---------- форма ---------- */
  var form = $("#bform");
  if (form) {
    var phone = $("#f-contact");
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var ok = true;
      $$("[required]", form).forEach(function (el) {
        var f = el.closest(".fld"), bad = !el.value.trim();
        f.classList.toggle("err", bad);
        if (bad && ok) { el.focus(); ok = false; }
      });
      if (!ok) return;
      var btn = $("button[type=submit]", form);
      btn.classList.add("loading"); btn.innerHTML = '<i class="ti ti-loader-2"></i>Отправляем…';
      setTimeout(function () { form.classList.add("sent"); }, 900);
    });
    $$("[required]", form).forEach(function (el) {
      el.addEventListener("input", function () { if (el.value.trim()) el.closest(".fld").classList.remove("err"); });
    });
    $("#again") && $("#again").addEventListener("click", function () {
      form.reset(); form.classList.remove("sent");
      var btn = $("button[type=submit]", form); btn.classList.remove("loading"); btn.innerHTML = '<i class="ti ti-calendar-heart"></i>Забронировать дату';
    });
  }

  /* ---------- появление при прокрутке ---------- */
  var rv = $$(".rv");
  if ("IntersectionObserver" in window) {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); } });
    }, { rootMargin: "0px 0px -8% 0px" });
    rv.forEach(function (el) { io.observe(el); });
    /* запасной вариант: если наблюдатель не сработал, показать то, что уже на экране */
    setTimeout(function () {
      rv.forEach(function (el) { if (el.getBoundingClientRect().top < window.innerHeight) el.classList.add("in"); });
    }, 1200);
  } else {
    rv.forEach(function (el) { el.classList.add("in"); });
  }
})();
