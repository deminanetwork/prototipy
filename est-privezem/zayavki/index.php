<?php
// Список заказов с сайта. Вход по паролю, заказы лежат на этом хостинге вне сайта.
// 16.12.2026: выбор месяца, сумма за месяц, отметки «Выполнен» / «Отменён» (statusy.json), выгрузка для Excel за месяц.
declare(strict_types=1);

$priv = require dirname(__DIR__) . '/zayavki-put.php';
$cfg  = is_readable($priv . '/config.php') ? require $priv . '/config.php' : [];
$saytName = (string)($cfg['site_name'] ?? 'сайта');

// 16.12.2026: вход — через кабинет (estprivezem.ru/admin/), только для роли «Владелец». Отдельного пароля больше нет.
// Не вошёл — отправляем на вход в кабинет, после входа кабинет вернёт сюда. Менеджеру страница закрыта.
require dirname(__DIR__) . '/admin/lib/boot.php';
require dirname(__DIR__) . '/admin/lib/auth.php';
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
$kto = current_user();
if (!$kto) {
    header('Location: ../admin/?next=zayavki', true, 302);
    exit;
}
if (($kto['role'] ?? '') !== 'owner') {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Заказы</title>'
        . '<p style="font:17px/1.5 system-ui,sans-serif;max-width:480px;margin:15vh auto;padding:0 20px">Страница заказов доступна только владельцу магазина. '
        . '<a href="../admin/">Вернуться в кабинет</a></p>');
}
umask(0077);

// Отметки заказов: { "12": "done" | "cancel" }
$stFile  = $priv . '/statusy.json';
$statusy = is_readable($stFile) ? (json_decode((string)file_get_contents($stFile), true) ?: []) : [];
$STATUS  = ['done' => 'Выполнен', 'cancel' => 'Отменён'];
// 18.12.2026: оплата картой на сайте (Т-Банк) — статус из уведомлений банка
require_once dirname(__DIR__) . '/zayavka-oplata.php';
$oplaty = oplaty($priv);
$OPL = static function (?array $o): array {
    if (!$o) return ['', ''];
    $t = !empty($o['test']) ? ' (тест)' : '';
    return match ($o['status'] ?? '') {
        'CONFIRMED' => ['pay-ok', (($o['vid'] ?? '') === 'qr' ? 'Оплачен по QR' : 'Оплачен онлайн') . $t],
        'QR_WAIT' => ['pay-wait', 'Оплата по QR при получении' . $t],
        'REFUNDED' => ['pay-no', 'Деньги возвращены' . $t],
        'PARTIAL_REFUNDED' => ['pay-wait', 'Частичный возврат' . $t],
        'REJECTED', 'AUTH_FAIL', 'DEADLINE_EXPIRED', 'CANCELED', 'REVERSED', 'INIT_FAIL' => ['pay-no', 'Не оплачен' . $t],
        default => ['pay-wait', 'Ждёт оплаты' . $t],
    };
};
$token   = hash_hmac('sha256', 'statusy', (string)$_SESSION['csrf']);  // защита формы: отметку можно поставить только с этой страницы

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $n = (int)($_POST['n'] ?? 0);
    $st = (string)($_POST['st'] ?? '');
    if (!hash_equals($token, (string)($_POST['t'] ?? '')) || $n < 1) { http_response_code(400); exit('Ошибка формы'); }
    $fh = fopen($stFile, 'c+');
    flock($fh, LOCK_EX);
    $cur = json_decode((string)stream_get_contents($fh), true) ?: [];
    if (isset($STATUS[$st])) $cur[(string)$n] = $st; else unset($cur[(string)$n]);
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($cur));
    flock($fh, LOCK_UN);
    fclose($fh);
    $m = preg_replace('/[^0-9a-z-]/', '', (string)($_POST['m'] ?? ''));
    header('Location: ./' . ($m !== '' ? '?m=' . $m : '') . '#z' . $n, true, 303);
    exit;
}

$zayavki = [];
if (is_readable($priv . '/zayavki.jsonl')) {
    foreach (file($priv . '/zayavki.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $z = json_decode($line, true);
        if (is_array($z)) $zayavki[] = $z;
    }
}

// Месяц заказа из даты «16.12.2026 14:05» → «2026-12»
$mesyacZ = static fn(array $z) => preg_match('/^\d{2}\.(\d{2})\.(\d{4})/', (string)($z['data'] ?? ''), $mm) ? $mm[2] . '-' . $mm[1] : '';
$MES = ['01' => 'январь', '02' => 'февраль', '03' => 'март', '04' => 'апрель', '05' => 'май', '06' => 'июнь',
        '07' => 'июль', '08' => 'август', '09' => 'сентябрь', '10' => 'октябрь', '11' => 'ноябрь', '12' => 'декабрь'];
$mesNazv = static fn(string $m) => ($MES[substr($m, 5, 2)] ?? $m) . ' ' . substr($m, 0, 4);
$summaZ  = static fn(array $z) => (int)preg_replace('/\D/', '', (string)($z['polya']['Итого'] ?? ''));
$rub     = static fn(int $v) => number_format($v, 0, ',', ' ') . ' ₽';

$mesyacy = [];
foreach ($zayavki as $z) { $k = $mesyacZ($z); if ($k !== '') $mesyacy[$k] = true; }
$seychas = (new DateTime('now', new DateTimeZone('Europe/Saratov')))->format('Y-m');
$mesyacy[$seychas] = true;
krsort($mesyacy);
$mesyacy = array_keys($mesyacy);
$m = (string)($_GET['m'] ?? $seychas);
if ($m !== 'all' && !in_array($m, $mesyacy, true)) $m = $seychas;
$vybor = $m === 'all' ? $zayavki : array_values(array_filter($zayavki, fn($z) => $mesyacZ($z) === $m));

// Итоги: отменённые в сумму не входят
$itog = ['vse' => 0, 'done' => 0, 'novye' => 0, 'cancel' => 0, 'summa' => 0, 'summaDone' => 0];
foreach ($vybor as $z) {
    $st = $statusy[(string)$z['n']] ?? '';
    $itog['vse']++;
    if ($st === 'cancel') { $itog['cancel']++; continue; }
    $itog['summa'] += $summaZ($z);
    if ($st === 'done') { $itog['done']++; $itog['summaDone'] += $summaZ($z); } else $itog['novye']++;
}

// Выгрузка для Excel за выбранный месяц: UTF-8 с BOM, разделитель «;»
if (isset($_GET['csv'])) {
    $kolonki = [];
    foreach ($vybor as $z) foreach (array_keys($z['polya'] ?? []) as $k) $kolonki[$k] = true;
    $kolonki = array_keys($kolonki);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="zakazy-' . ($m === 'all' ? 'vse' : $m) . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_merge(['№', 'Дата', 'Статус', 'Сумма, ₽'], $kolonki), ';', '"', '');
    foreach ($vybor as $z) {
        $st = $statusy[(string)$z['n']] ?? '';
        $row = [$z['n'], $z['data'], ($STATUS[$st] ?? 'Новый') . (($op = $OPL($oplaty[(string)$z['n']] ?? null)[1]) ? ', ' . $op : ''), $summaZ($z)];
        foreach ($kolonki as $k) $row[] = $z['polya'][$k] ?? '';
        fputcsv($out, $row, ';', '"', '');
    }
    fputcsv($out, [], ';', '"', '');
    fputcsv($out, ['', 'Итого без отменённых', '', $itog['summa']], ';', '"', '');
    fputcsv($out, ['', 'Из них выполнено', '', $itog['summaDone']], ';', '"', '');
    exit;
}

$vybor = array_reverse($vybor);
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Заказы — <?= $e($saytName) ?></title>
<style>
  :root{--ink:#1F2A24;--soft:#5E6A62;--bg:#F6F1E8;--card:#fff;--line:rgba(31,42,36,.12);--akcent:#254C3B;--terra:#C25A2E;--ok:#2E7D4F;--no:#A33A2A}
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 -apple-system,"Segoe UI",Roboto,Arial,sans-serif;-webkit-font-smoothing:antialiased}
  .wrap{max-width:900px;margin:0 auto;padding:36px 16px 80px}
  h1{font-size:26px;font-weight:600;margin:0 0 4px}
  .sub{color:var(--soft);font-size:14px;margin:0}
  .bar{display:flex;gap:12px 16px;align-items:center;flex-wrap:wrap;margin:18px 0 16px}
  .btn{display:inline-block;padding:10px 16px;border-radius:999px;background:var(--akcent);color:#fff;text-decoration:none;font-size:14px;border:0;cursor:pointer;font:inherit;font-size:14px}
  select{font:inherit;font-size:15px;padding:9px 12px;border-radius:10px;border:1px solid var(--line);background:#fff;color:var(--ink)}
  .itog{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:0 0 26px}
  .itog div{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:12px 14px}
  .itog b{display:block;font-size:20px;font-weight:600}
  .itog span{font-size:13px;color:var(--soft)}
  .itog .main{border-color:var(--akcent)}
  .z{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:18px 20px;margin-bottom:14px;scroll-margin-top:20px}
  .z:target{outline:2px solid var(--akcent);outline-offset:2px}
  .z.cancel{opacity:.55}
  .z-top{display:flex;gap:10px;align-items:baseline;flex-wrap:wrap;margin-bottom:10px}
  .z-n{font-size:18px;font-weight:600}
  .z-tag{font-size:12px;padding:3px 10px;border-radius:999px;background:#EDE6DA;color:var(--soft)}
  .z-tag.done{background:#DCEFE2;color:var(--ok)}
  .z-tag.cancel{background:#F6DEDA;color:var(--no)}
  .z-tag.pay-ok{background:#DCEFE2;color:var(--ok)}.z-tag.pay-wait{background:#F7E7CF;color:#9A5B12}.z-tag.pay-no{background:#F6DEDA;color:var(--no)}
  .z-date{color:var(--soft);font-size:13px;margin-left:auto}
  dl{display:grid;grid-template-columns:max-content 1fr;gap:6px 16px;margin:0}
  dt{color:var(--soft)}
  dd{margin:0;overflow-wrap:anywhere}
  dd a{color:var(--akcent)}
  .qr-btn{margin-top:16px;padding:12px 18px}
  .st{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;padding-top:14px;border-top:1px solid var(--line)}
  .st button{font:inherit;font-size:14px;padding:8px 14px;border-radius:999px;border:1px solid var(--line);background:#fff;color:var(--ink);cursor:pointer}
  .st button.on-done{background:var(--ok);border-color:var(--ok);color:#fff}
  .st button.on-cancel{background:var(--no);border-color:var(--no);color:#fff}
  .nav-k{margin:0 0 10px;font-size:15px;color:var(--soft)}.nav-k a{color:inherit}
  .empty{background:var(--card);border-radius:16px;padding:28px;color:var(--soft)}
  @media(max-width:640px){.itog{grid-template-columns:1fr 1fr}}
  @media(max-width:560px){.qr-btn{display:block;text-align:center}dl{grid-template-columns:1fr;gap:0}dt{margin-top:8px;font-size:13px}.z-date{margin-left:0;width:100%}}
</style>
</head>
<body>
<div class="wrap">
  <p class="nav-k"><a href="../admin/">← Кабинет</a> · <a href="oplata.php">Оплата картой</a> · <?= $e((string)($kto['name'] ?? $kto['login'])) ?></p>
  <h1>Заказы с сайта</h1>
  <p class="sub"><?= $e($saytName) ?> · всего заказов: <?= count($zayavki) ?> · главная копия — на хостинге сайта в России</p>
  <div class="bar">
    <form method="get">
      <select name="m" onchange="this.form.submit()" aria-label="Месяц">
<?php foreach ($mesyacy as $k): ?>
        <option value="<?= $e($k) ?>"<?= $k === $m ? ' selected' : '' ?>><?= $e(mb_convert_case($mesNazv($k), MB_CASE_TITLE)) ?></option>
<?php endforeach; ?>
        <option value="all"<?= $m === 'all' ? ' selected' : '' ?>>Все месяцы</option>
      </select>
      <noscript><button class="btn">Показать</button></noscript>
    </form>
    <a class="btn" href="?m=<?= $e($m) ?>&amp;csv=1">Скачать для Excel<?= $m === 'all' ? '' : ' за ' . $e($mesNazv($m)) ?></a>
  </div>
  <div class="itog">
    <div class="main"><b><?= $rub($itog['summa']) ?></b><span>сумма без отменённых</span></div>
    <div><b><?= $itog['novye'] ?></b><span>новых, без отметки</span></div>
    <div><b><?= $itog['done'] ?></b><span>выполнено на <?= $rub($itog['summaDone']) ?></span></div>
    <div><b><?= $itog['cancel'] ?></b><span>отменено</span></div>
  </div>
<?php if (!$vybor): ?>
  <div class="empty"><?= $zayavki ? 'В этом месяце заказов нет.' : 'Заказов пока нет. Как только покупатель оформит заказ на сайте, он появится здесь, а вам придёт сообщение в Max и письмо на почту.' ?></div>
<?php endif; ?>
<?php foreach ($vybor as $z): $st = $statusy[(string)$z['n']] ?? ''; ?>
  <article class="z<?= $st === 'cancel' ? ' cancel' : '' ?>" id="z<?= (int)$z['n'] ?>">
    <div class="z-top">
      <span class="z-n">№ <?= (int)$z['n'] ?></span>
      <span class="z-tag <?= $e($st) ?>"><?= $e($STATUS[$st] ?? 'Новый') ?></span>
<?php [$opK, $opT] = $OPL($oplaty[(string)$z['n']] ?? null); if ($opT): ?>      <span class="z-tag <?= $opK ?>"><?= $e($opT) ?></span>
<?php endif; ?>      <span class="z-date"><?= $e($z['data']) ?></span>
    </div>
    <dl>
<?php foreach (($z['polya'] ?? []) as $k => $v): ?>
      <dt><?= $e($k) ?></dt>
      <dd><?php if ($k === 'Телефон' || $k === 'Телефон получателя'): ?><a href="tel:<?= $e(preg_replace('/[^\d+]/', '', $v)) ?>"><?= $e($v) ?></a><?php elseif ($k === 'Итого'): ?><b><?= $e($v) ?></b><?php else: ?><?= nl2br($e($v)) ?><?php endif; ?></dd>
<?php endforeach; ?>
    </dl>
<?php $op = $oplaty[(string)$z['n']] ?? null;
  if ($st !== 'cancel' && !empty($op['chek']) && !in_array($op['status'] ?? '', ['CONFIRMED', 'REFUNDED', 'PARTIAL_REFUNDED'], true)): ?>
    <a class="btn qr-btn" href="qr.php?n=<?= (int)$z['n'] ?>">Показать QR-код для оплаты</a>
<?php endif; ?>
    <form class="st" method="post">
      <input type="hidden" name="n" value="<?= (int)$z['n'] ?>">
      <input type="hidden" name="t" value="<?= $e($token) ?>">
      <input type="hidden" name="m" value="<?= $e($m) ?>">
      <button name="st" value="<?= $st === 'done' ? '' : 'done' ?>" class="<?= $st === 'done' ? 'on-done' : '' ?>"><?= $st === 'done' ? '✓ Выполнен' : 'Выполнен' ?></button>
      <button name="st" value="<?= $st === 'cancel' ? '' : 'cancel' ?>" class="<?= $st === 'cancel' ? 'on-cancel' : '' ?>"><?= $st === 'cancel' ? '✕ Отменён' : 'Отменён' ?></button>
    </form>
  </article>
<?php endforeach; ?>
</div>
</body>
</html>
