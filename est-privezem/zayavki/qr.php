<?php
// Оплата при получении по QR-коду (СБП): владелец открывает страницу на телефоне у покупателя.
// Код создаёт Т-Банк на точную сумму заказа. Страница сама замечает оплату. Только для роли «Владелец».
declare(strict_types=1);

$priv = require dirname(__DIR__) . '/zayavki-put.php';
$cfg  = is_readable($priv . '/config.php') ? require $priv . '/config.php' : [];
require dirname(__DIR__) . '/zayavka-oplata.php';
require dirname(__DIR__) . '/admin/lib/boot.php';
require dirname(__DIR__) . '/admin/lib/auth.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$kto = current_user();
$sprosStatus = isset($_GET['st']);
if (!$kto) {
    if ($sprosStatus) { http_response_code(401); exit; }
    header('Location: ../admin/?next=zayavki', true, 302);
    exit;
}
if (($kto['role'] ?? '') !== 'owner') { http_response_code(403); exit('Страница доступна только владельцу магазина.'); }
umask(0077);
session_write_close();

$n = (int)($_GET['n'] ?? 0);
$c = tbankCfg($priv);

// Страница каждые несколько секунд спрашивает, прошла ли оплата
if ($sprosStatus) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['oplachen' => $c && $n > 0 && qrOplachen($c, $priv, $n)]);
    exit;
}

$z = null;
foreach (is_readable($priv . '/zayavki.jsonl') ? file($priv . '/zayavki.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
    $x = json_decode($line, true);
    if (is_array($x) && (int)($x['n'] ?? 0) === $n) $z = $x;
}
$otm = is_readable($priv . '/statusy.json') ? (json_decode((string)file_get_contents($priv . '/statusy.json'), true) ?: []) : [];
if (!$z) { http_response_code(404); $q = ['err' => 'Такого заказа нет.']; }
elseif (($otm[(string)$n] ?? '') === 'cancel') $q = ['err' => 'Заказ отмечен как отменённый. Снимите отметку в списке заказов, если его всё же нужно оплатить.'];
elseif (!$c) $q = ['err' => 'Оплата через Т-Банк выключена. Включите её на странице «Оплата картой».'];
else $q = qrSozdat($c, $cfg, $priv, $n);

$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$p = $z['polya'] ?? [];
$summa = (int)(oplaty($priv)[(string)$n]['summa'] ?? 0);
$nazad = './?m=all#z' . $n;
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Оплата по QR — заказ № <?= $n ?></title>
<style>
  :root{--ink:#1F2A24;--soft:#5E6A62;--bg:#F6F1E8;--line:rgba(31,42,36,.12);--akcent:#254C3B;--ok:#2E7D4F}
  *{box-sizing:border-box}[hidden]{display:none!important}
  body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.5 -apple-system,"Segoe UI",Roboto,Arial,sans-serif;-webkit-font-smoothing:antialiased}
  .wrap{max-width:440px;margin:0 auto;padding:16px 16px 40px}
  .nav-k{margin:0 0 12px;font-size:15px}.nav-k a{display:inline-block;padding:8px 0;color:var(--soft)}
  .card{background:#fff;border:1px solid var(--line);border-radius:20px;padding:20px;text-align:center}
  h1{font-size:17px;font-weight:600;margin:0;color:var(--soft)}
  .sum{font-size:38px;line-height:1.15;font-weight:700;margin:2px 0 12px}
  .qr{display:block;width:100%;max-width:320px;aspect-ratio:1;margin:0 auto;background:#fff}
  .txt{margin:14px 0 0}
  .wait{display:flex;gap:10px;align-items:center;justify-content:center;margin:14px 0 0;color:#9A5B12;font-size:15px}
  .wait i{width:10px;height:10px;border-radius:50%;background:#D98A2B;animation:p 1.4s infinite}
  @keyframes p{50%{opacity:.25}}@media(prefers-reduced-motion:reduce){.wait i{animation:none}}
  .ok b{display:block;font-size:26px;line-height:1.25;color:var(--ok);margin:8px 0 6px}
  .ok svg{width:84px;height:84px;color:var(--ok)}
  .err{text-align:left}.err b{display:block;font-size:19px;margin-bottom:6px}
  .test{background:#FFE9A8;border-radius:12px;padding:10px 14px;margin:0 0 12px;font-size:14px}
  .btn{display:block;padding:14px 16px;border-radius:999px;background:var(--akcent);color:#fff;text-decoration:none;text-align:center;font-weight:600;margin-top:16px}
  .kto{margin:14px 4px 0;color:var(--soft);font-size:14.5px;overflow-wrap:anywhere}
</style>
</head>
<body>
<div class="wrap">
  <p class="nav-k"><a href="<?= $e($nazad) ?>">← К заказам</a></p>
<?php if ($c && str_ends_with($c['terminal'], 'DEMO')): ?>
  <p class="test">Тестовый режим: деньги не списываются.</p>
<?php endif; ?>
  <div class="card ok" id="gotovo"<?= empty($q['oplachen']) ? ' hidden' : '' ?> role="status">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8.5 12.3 2.4 2.4 4.8-5"/></svg>
    <b>Оплачено</b>
    Заказ № <?= $n ?><?= $summa ? ', ' . $e(number_format($summa / 100, 0, '', "\u{00A0}")) . "\u{00A0}₽" : '' ?>. Чек придёт покупателю на почту.
    <a class="btn" href="<?= $e($nazad) ?>">Вернуться к заказам</a>
  </div>
<?php if (!empty($q['err'])): ?>
  <div class="card err">
    <b>Код не создан</b>
    <?= $e($q['err']) ?>

<?php if ($z && $c): ?>    <a class="btn" href="qr.php?n=<?= $n ?>">Попробовать ещё раз</a>
<?php endif; ?>
  </div>
<?php elseif (!empty($q['svg'])): ?>
  <div class="card" id="kod">
    <h1>Заказ № <?= $n ?></h1>
    <div class="sum"><?= $e(number_format($summa / 100, 0, '', "\u{00A0}")) ?>&nbsp;₽</div>
    <img class="qr" src="data:image/svg+xml;base64,<?= base64_encode($q['svg']) ?>" alt="QR-код для оплаты заказа № <?= $n ?>">
    <p class="txt">Наведите камеру телефона на&nbsp;код и&nbsp;подтвердите оплату в&nbsp;приложении банка</p>
    <p class="wait" id="zhdem"><i></i><span>Ждём оплату</span></p>
  </div>
<?php endif; ?>
<?php if ($z): ?>
  <p class="kto"><?= $e($p['Получатель'] ?? $p['Имя'] ?? '') ?> · <?= $e($p['Адрес'] ?? '') ?></p>
<?php endif; ?>
</div>
<?php if (!empty($q['svg'])): ?>
<script>
(function () {
  var kod = document.getElementById('kod'), gotovo = document.getElementById('gotovo'), txt = document.querySelector('#zhdem span'), sboy = 0;
  function spros() {
    fetch('qr.php?n=<?= $n ?>&st=1', { cache: 'no-store' })
      .then(function (r) { if (!r.ok) throw 0; return r.json(); })
      .then(function (j) {
        sboy = 0; txt.textContent = 'Ждём оплату';
        if (j.oplachen) { kod.hidden = true; gotovo.hidden = false; scrollTo(0, 0); return; }
        setTimeout(spros, 4000);
      })
      .catch(function () { if (++sboy > 1) txt.textContent = 'Нет связи, проверяем снова. Можно обновить страницу'; setTimeout(spros, 5000); });
  }
  setTimeout(spros, 4000);
})();
</script>
<?php endif; ?>
</body>
</html>
