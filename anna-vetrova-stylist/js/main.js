(function () {
  var T = window.typo || function (s) { return s; };
  var page = document.body.dataset.page;
  var home = page === "home" ? "" : "index.html";
  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]; }); }
  function t(s) { return esc(T(s)); }

  /* ---------- шапка и подвал ---------- */
  var nav = [["#formaty", "Форматы и цены"], ["#kak", "Как проходит"], ["#istorii", "Истории"], ["#voprosy", "Вопросы"]];
  var hdr = $("#hdr");
  if (hdr) {
    hdr.innerHTML =
      '<div class="wrap">' +
      '<a class="logo" href="' + (home || "#top") + '"><b>Анна Ветрова</b><span>персональный стилист</span></a>' +
      '<nav class="nav" aria-label="Разделы">' + nav.map(function (n) { return '<a href="' + home + n[0] + '">' + n[1] + "</a>"; }).join("") + "</nav>" +
      '<div class="hdr-cta">' +
      '<a class="icon-btn tg" href="#" data-demo="Telegram Анны" aria-label="Написать в Telegram"><i class="ti ti-brand-telegram"></i></a>' +
      '<a class="btn btn-main" href="' + home + '#zapis">Записаться</a>' +
      '<button class="icon-btn burger" type="button" aria-label="Открыть меню" aria-expanded="false"><i class="ti ti-menu-2"></i></button>' +
      "</div></div>" +
      '<div class="mnav" id="mnav">' + nav.map(function (n) { return '<a href="' + home + n[0] + '">' + n[1] + "</a>"; }).join("") +
      '<a class="btn btn-main" href="' + home + '#zapis">Записаться на знакомство</a></div>';
    var burger = $(".burger", hdr), mnav = $("#mnav");
    burger.addEventListener("click", function () {
      var open = mnav.classList.toggle("open");
      burger.setAttribute("aria-expanded", open);
      burger.innerHTML = open ? '<i class="ti ti-x"></i>' : '<i class="ti ti-menu-2"></i>';
    });
    $$("a", mnav).forEach(function (a) { a.addEventListener("click", function () { mnav.classList.remove("open"); burger.setAttribute("aria-expanded", false); burger.innerHTML = '<i class="ti ti-menu-2"></i>'; }); });
  }

  var ftr = $("#ftr");
  if (ftr) {
    ftr.innerHTML =
      '<div class="wrap"><div class="ftr-grid">' +
      '<div><a class="logo" href="' + (home || "#top") + '"><b>Анна Ветрова</b><span>персональный стилист</span></a>' +
      '<p style="margin-top:16px;font-size:14px">' + t("Разбор гардероба, шопинг-сопровождение и капсула под ключ. Петербург и онлайн по всей России.") + "</p></div>" +
      '<div><b class="t">Разделы</b><ul>' + nav.map(function (n) { return '<li><a href="' + home + n[0] + '">' + n[1] + "</a></li>"; }).join("") + "</ul></div>" +
      '<div><b class="t">Связаться</b><ul>' +
      '<li><a href="#" data-demo="Telegram Анны">Telegram</a></li><li><a href="#" data-demo="WhatsApp Анны">WhatsApp</a></li>' +
      '<li><a href="' + home + '#zapis">Записаться на знакомство</a></li></ul></div>' +
      '<div><b class="t">Где работаю</b><ul><li>' + t("Санкт-Петербург — выезд к вам") + "</li><li>" + t("Онлайн — по всей России") + "</li></ul>" +
      '<div class="need"><i class="ti ti-paperclip"></i><div><b>Нужно от вас:</b> ' + t("телефон, ИП или самозанятость для реквизитов.") + "</div></div></div>" +
      "</div>" +
      '<div class="ftr-bottom"><span>' + t("Учебный концепт для портфолио: клиент и истории вымышлены.") + ' <a href="#" data-demo="Политика конфиденциальности">Политика конфиденциальности</a></span>' +
      "<span>Прототип: Демина Галина. Разработка сайтов для малого бизнеса</span></div></div>";
  }

  /* ---------- шапка уменьшается, мобильная панель ---------- */
  var mbar = $("#mbar");
  function onScroll() {
    var y = window.scrollY;
    if (hdr) hdr.classList.toggle("small", y > 20);
    if (mbar) {
      var form = $("#zapis");
      var nearForm = form && form.getBoundingClientRect().top < window.innerHeight * 0.8 && form.getBoundingClientRect().bottom > 0;
      mbar.classList.toggle("show", y > 560 && !nearForm);
    }
  }
  window.addEventListener("scroll", onScroll, { passive: true });
  onScroll();

  /* ---------- всплывашка «в прототипе не подключено» ---------- */
  var toast = $("#toast"), tt;
  function say(msg) {
    if (!toast) return;
    toast.textContent = msg;
    toast.classList.add("show");
    clearTimeout(tt);
    tt = setTimeout(function () { toast.classList.remove("show"); }, 2600);
  }
  document.addEventListener("click", function (e) {
    var a = e.target.closest("[data-demo]");
    if (a) { e.preventDefault(); say(a.dataset.demo + " — в прототипе не подключено"); }
  });

  /* ---------- форматы ---------- */
  var F = window.FORMATS || [];
  var fbox = $("#formats");
  if (fbox) {
    fbox.innerHTML = F.map(function (f, i) {
      var cls = "fmt rv" + (f.main ? " main" : "");
      return '<article class="' + cls + '">' +
        '<span class="hole" aria-hidden="true"></span>' +
        (f.main ? '<span class="tag accent">самый полный формат</span>' : '<span class="tag">' + t(f.unit) + "</span>") +
        "<h3>" + t(f.name) + "</h3>" +
        '<div class="time">' + t(f.time) + "</div>" +
        '<p class="lead">' + t(f.lead) + "</p>" +
        '<div class="price"><b class="num">' + t(f.price) + "</b><span>" + t(f.unit) + "</span></div>" +
        "<ul>" + f.items.map(function (x) { return "<li>" + t(x) + "</li>"; }).join("") + "</ul>" +
        '<div class="fit"><b>Подходит, если:</b> ' + t(f.fit.charAt(0).toLowerCase() + f.fit.slice(1)) + "</div>" +
        '<a class="btn ' + (f.main ? "btn-main" : "btn-line") + '" href="#zapis" data-format="' + f.id + '">' +
        (f.id === "gift" ? "Подарить сертификат" : "Записаться на знакомство") + "</a>" +
        "</article>";
    }).join("");
  }

  /* выбор формата в форме */
  var sel = $("#f-format");
  if (sel) {
    F.forEach(function (f) {
      var o = document.createElement("option");
      o.value = f.id; o.textContent = T(f.name + " — " + f.price);
      sel.appendChild(o);
    });
  }
  document.addEventListener("click", function (e) {
    var b = e.target.closest("[data-format]");
    if (b && sel && b.dataset.format !== undefined) sel.value = b.dataset.format;
  });

  /* ---------- истории ---------- */
  var C = window.CASES || [];
  var phs = [["", "ti-hanger"], ["green", "ti-shirt"], ["rust", "ti-shoe"], ["", "ti-umbrella"]];
  function caseCard(c, i) {
    var p = phs[i % phs.length];
    return '<a class="case rv" href="case.html?id=' + c.id + '">' +
      '<div class="ph ' + p[0] + '"><i class="ti ' + p[1] + '"></i><small><b>Нужен кадр</b>' + t("комплект из альбома клиента, можно без лица") + "</small></div>" +
      '<div class="case-body">' +
      '<div class="case-who">' + t(c.name + " · " + c.role) + "</div>" +
      "<h3>" + t(c.title) + "</h3>" +
      '<div class="case-meta"><span>' + t(c.format) + "</span><span>" + t(c.budget) + "</span><span>" + t(c.result) + "</span></div>" +
      "<blockquote>«" + t(c.quote) + "»</blockquote>" +
      '<span class="more">Читать историю <i class="ti ti-arrow-right"></i></span>' +
      "</div></a>";
  }
  var cbox = $("#cases");
  if (cbox) cbox.innerHTML = C.map(caseCard).join("");

  /* ---------- страница истории ---------- */
  if (page === "case") {
    var id = new URLSearchParams(location.search).get("id");
    var idx = Math.max(0, C.findIndex(function (c) { return c.id === id; }));
    var c = C[idx];
    document.title = c.name + " — " + c.title + " · Анна Ветрова";
    $("#crumb").textContent = T(c.name);
    $("#c-who").textContent = T(c.name + " · " + c.role);
    $("#c-title").textContent = T(c.title);
    $("#c-lead").textContent = T(c.lead);
    $("#c-facts").innerHTML = [["Формат", c.format], ["Бюджет", c.budget.replace(" на покупки", "")], ["Итог", c.result], ["Срок", c.time]]
      .map(function (x) { return "<div><span>" + x[0] + "</span><b>" + t(x[1]) + "</b></div>"; }).join("");
    $("#c-before").textContent = T(c.before);
    $("#c-did").innerHTML = c.did.map(function (x) { return "<li>" + t(x) + "</li>"; }).join("");
    $("#c-after").textContent = T(c.after);
    $("#c-quote").textContent = "«" + T(c.quote) + "»";
    var shots = [
      ["", "ti-hanger", "шкаф до разбора, общий план"],
      ["green", "ti-shirt", "отобранные вещи на рейле"],
      ["rust", "ti-shopping-bag", "примерка на шопинге"],
      ["", "ti-photo", "страница из альбома комплектов"]
    ];
    var main = $("#g-main"), th = $("#g-thumbs");
    function show(k) {
      var s = shots[k];
      main.className = "ph main-ph " + s[0];
      main.innerHTML = '<i class="ti ' + s[1] + '"></i><small><b>Нужен кадр ' + (k + 1) + " из 4</b>" + t(s[2]) + "</small>";
      $$("button", th).forEach(function (b, j) { b.classList.toggle("on", j === k); b.setAttribute("aria-pressed", j === k); });
    }
    th.innerHTML = shots.map(function (s, k) {
      return '<button type="button" aria-label="Кадр ' + (k + 1) + '"><div class="ph ' + s[0] + '"><i class="ti ' + s[1] + '"></i><small>' + (k + 1) + "</small></div></button>";
    }).join("");
    $$("button", th).forEach(function (b, k) { b.addEventListener("click", function () { show(k); }); });
    show(0);
    var others = C.map(function (x, i) { return [x, i]; }).filter(function (p) { return p[1] !== idx; }).slice(0, 2);
    $("#c-more").innerHTML = others.map(function (p) { return caseCard(p[0], p[1]); }).join("");
    var fmt = F.find(function (f) { return c.format.indexOf(f.name) === 0; }) || F[2];
    $("#c-fmt").textContent = T(fmt.name);
    $("#c-fmt-price").textContent = T(fmt.price + " · " + fmt.unit);
  }

  /* ---------- квиз ---------- */
  var Q = [
    { q: "Что сейчас важнее?", o: [
      ["ti-hanger", "Разобраться с тем, что уже есть", "have"],
      ["ti-shopping-bag", "Купить недостающее", "buy"],
      ["ti-sparkles", "Обновить гардероб целиком", "all"],
      ["ti-gift", "Сделать подарок близкому", "gift"]] },
    { q: "Где вы находитесь?", o: [
      ["ti-building-arch", "В Петербурге или рядом", "spb"],
      ["ti-world", "В другом городе", "far"]] },
    { q: "Сколько времени готовы выделить?", o: [
      ["ti-clock", "Один вечер или полдня", "short"],
      ["ti-calendar", "Пару встреч за две недели", "long"],
      ["ti-device-laptop", "Удобнее без встреч, в переписке", "remote"]] }
  ];
  var qbox = $("#quiz");
  if (qbox) {
    var step = 0, ans = [];
    function pick() {
      var a = ans[0], b = ans[1], c = ans[2];
      if (a === "gift") return "gift";
      if (b === "far" || c === "remote") return "online";
      if (a === "all" || c === "long") return "capsule";
      if (a === "buy") return "shopping";
      return "razbor";
    }
    function render() {
      if (step < Q.length) {
        var q = Q[step];
        qbox.innerHTML =
          '<div class="quiz-top"><span>Вопрос ' + (step + 1) + " из " + Q.length + "</span><span>≈ 30 секунд</span></div>" +
          '<div class="quiz-bar"><i style="width:' + ((step + 1) / Q.length * 100) + '%"></i></div>' +
          "<h3>" + t(q.q) + "</h3>" +
          '<div class="opts">' + q.o.map(function (o) { return '<button class="opt" type="button" data-v="' + o[2] + '"><i class="ti ' + o[0] + '"></i>' + t(o[1]) + "</button>"; }).join("") + "</div>" +
          '<div class="quiz-nav"><button class="quiz-back" type="button"' + (step ? "" : " hidden") + '><i class="ti ti-arrow-left"></i>Назад</button></div>';
        $$(".opt", qbox).forEach(function (b) {
          b.addEventListener("click", function () { ans[step] = b.dataset.v; step++; if (step === 1 && ans[0] === "gift") step = Q.length; render(); });
        });
        $(".quiz-back", qbox).addEventListener("click", function () { step--; render(); });
      } else {
        var f = F.find(function (x) { return x.id === pick(); });
        qbox.innerHTML =
          '<div class="quiz-top"><span>Готово</span><span></span></div><div class="quiz-bar"><i style="width:100%"></i></div>' +
          '<div class="result"><span class="tag accent">вам подойдёт</span><h3>' + t(f.name) + "</h3>" +
          '<div class="price num">' + t(f.price) + '</div><p style="font-size:15px;margin-top:-6px">' + t(f.unit + " · " + f.time) + "</p>" +
          "<p>" + t(f.lead) + "</p>" +
          '<div class="btn-row"><a class="btn btn-main" href="#zapis" data-format="' + f.id + '">' + (f.id === "gift" ? "Подарить сертификат" : "Записаться с этим форматом") + "</a>" +
          '<button class="btn btn-line" type="button" id="q-again">Пройти заново</button></div></div>';
        $("#q-again").addEventListener("click", function () { step = 0; ans = []; render(); });
      }
    }
    render();
  }

  /* ---------- форма ---------- */
  var fwrap = $("#form");
  if (fwrap) {
    var form = $("form", fwrap), phone = $("#f-phone");
    phone.addEventListener("input", function () {
      var d = phone.value.replace(/\D/g, "");
      if (d[0] === "7" || d[0] === "8") d = d.slice(1);
      d = d.slice(0, 10);
      var out = "+7";
      if (d.length) out += " (" + d.slice(0, 3);
      if (d.length >= 3) out += ")";
      if (d.length > 3) out += " " + d.slice(3, 6);
      if (d.length > 6) out += "-" + d.slice(6, 8);
      if (d.length > 8) out += "-" + d.slice(8, 10);
      phone.value = d.length ? out : "";
    });
    $$(".field input", form).forEach(function (i) { i.addEventListener("input", function () { i.closest(".field").classList.remove("err"); }); });
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var ok = true;
      var name = $("#f-name");
      if (!name.value.trim()) { name.closest(".field").classList.add("err"); ok = false; }
      if (phone.value.replace(/\D/g, "").length !== 11) { phone.closest(".field").classList.add("err"); ok = false; }
      if (!ok) { $(".field.err input", form).focus(); return; }
      var btn = $("button[type=submit]", form);
      btn.classList.add("loading");
      setTimeout(function () { btn.classList.remove("loading"); fwrap.classList.add("done"); }, 900);
    });
    $("#again").addEventListener("click", function () { form.reset(); fwrap.classList.remove("done"); });
  }

  /* ---------- появление при прокрутке (с запасным вариантом) ---------- */
  var rv = $$(".rv");
  if ("IntersectionObserver" in window) {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add("in"); io.unobserve(e.target); } });
    }, { rootMargin: "0px 0px -8% 0px" });
    rv.forEach(function (el) { io.observe(el); });
  }
  setTimeout(function () { if (!$(".rv.in")) rv.forEach(function (el) { el.classList.add("in"); }); }, 2500);
})();
