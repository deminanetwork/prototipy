<?php
// Список заказов с сайта. Вход по паролю, заказы лежат на этом хостинге вне сайта.
declare(strict_types=1);

$priv = require dirname(__DIR__) . '/zayavki-put.php';
$cfg  = is_readable($priv . '/config.php') ? require $priv . '/config.php' : [];
$saytName = (string)($cfg['site_name'] ?? 'сайта');

$given = $_SERVER['PHP_AUTH_PW'] ?? '';
if ($given === '') {
    // FastCGI не заполняет PHP_AUTH_PW — берём пароль из заголовка Authorization (его пробрасывает .htaccess)
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (stripos($auth, 'basic ') === 0) {
        $pair = base64_decode(substr($auth, 6), true);
        if ($pair !== false && str_contains($pair, ':')) $given = explode(':', $pair, 2)[1];
    }
}
$hash = (string)($cfg['admin_pass_hash'] ?? '');
if ($hash === '' || !password_verify((string)$given, $hash)) {
    usleep(400000);
    header('WWW-Authenticate: Basic realm="Zakazy", charset="UTF-8"');
    header('HTTP/1.0 401 Unauthorized');
    exit('Нужен пароль');
}
header('X-Robots-Tag: noindex, nofollow');

$zayavki = [];
if (is_readable($priv . '/zayavki.jsonl')) {
    foreach (file($priv . '/zayavki.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $z = json_decode($line, true);
        if (is_array($z)) $zayavki[] = $z;
    }
}

// Файл заявки — отдаём только после пароля
if (isset($_GET['f'])) {
    [$n, $f] = array_pad(explode('/', (string)$_GET['f'], 2), 2, '');
    $put = $priv . '/files/' . (int)$n . '/' . basename($f);
    if (!preg_match('/^\d+\.[a-z]+$/', basename($f)) || !is_file($put)) { http_response_code(404); exit('Нет файла'); }
    header('Content-Type: ' . (mime_content_type($put) ?: 'application/octet-stream'));
    header('Content-Disposition: inline; filename="zayavka-' . (int)$n . '-' . basename($f) . '"');
    readfile($put);
    exit;
}

// Выгрузка для Excel: UTF-8 с BOM, разделитель «;»
if (isset($_GET['csv'])) {
    $kolonki = [];
    foreach ($zayavki as $z) foreach (array_keys($z['polya'] ?? []) as $k) $kolonki[$k] = true;
    $kolonki = array_keys($kolonki);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="zakazy.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_merge(['№', 'Дата', 'Форма'], $kolonki, ['Файлов', 'Страница']), ';', '"', '');
    foreach ($zayavki as $z) {
        $row = [$z['n'], $z['data'], $z['forma'] ?? ''];
        foreach ($kolonki as $k) $row[] = $z['polya'][$k] ?? '';
        $row[] = count($z['fayly'] ?? []);
        $row[] = $z['stranica'] ?? '';
        fputcsv($out, $row, ';', '"', '');
    }
    exit;
}

$zayavki = array_reverse($zayavki);
$e = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Заказы — <?= $e($saytName) ?></title>
<style>
  :root{--ink:#1F2A24;--soft:#5E6A62;--bg:#F6F1E8;--card:#fff;--line:rgba(31,42,36,.12);--akcent:#254C3B}
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 -apple-system,"Segoe UI",Roboto,Arial,sans-serif;-webkit-font-smoothing:antialiased}
  .wrap{max-width:900px;margin:0 auto;padding:36px 16px 80px}
  h1{font-size:26px;font-weight:600;margin:0 0 4px}
  .sub{color:var(--soft);font-size:14px;margin:0}
  .bar{display:flex;gap:12px 16px;align-items:center;flex-wrap:wrap;margin:18px 0 26px}
  .btn{display:inline-block;padding:10px 16px;border-radius:999px;background:var(--akcent);color:#fff;text-decoration:none;font-size:14px}
  .z{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:18px 20px;margin-bottom:14px;scroll-margin-top:20px}
  .z:target{outline:2px solid var(--akcent);outline-offset:2px}
  .z-top{display:flex;gap:10px;align-items:baseline;flex-wrap:wrap;margin-bottom:10px}
  .z-n{font-size:18px;font-weight:600}
  .z-tag{font-size:12px;padding:3px 10px;border-radius:999px;background:#EDE6DA;color:var(--soft)}
  .z-date{color:var(--soft);font-size:13px;margin-left:auto}
  dl{display:grid;grid-template-columns:max-content 1fr;gap:6px 16px;margin:0}
  dt{color:var(--soft)}
  dd{margin:0;overflow-wrap:anywhere}
  dd a{color:var(--akcent)}
  .files{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
  .files a{font-size:13px;padding:6px 12px;border-radius:999px;border:1px solid var(--line);color:var(--ink);text-decoration:none}
  .page{margin-top:10px;font-size:12px;color:var(--soft);overflow-wrap:anywhere}
  .empty{background:var(--card);border-radius:16px;padding:28px;color:var(--soft)}
  @media(max-width:560px){dl{grid-template-columns:1fr;gap:0}dt{margin-top:8px;font-size:13px}.z-date{margin-left:0;width:100%}}
</style>
</head>
<body>
<div class="wrap">
  <h1>Заказы с сайта</h1>
  <p class="sub"><?= $e($saytName) ?> · всего заказов: <?= count($zayavki) ?></p>
  <div class="bar">
    <a class="btn" href="?csv=1">Скачать для Excel</a>
    <span class="sub">Главная копия заказов — здесь, на хостинге сайта в России</span>
  </div>
<?php if (!$zayavki): ?>
  <div class="empty">Заказов пока нет. Как только покупатель оформит заказ на сайте, он появится здесь, а вам придёт сообщение в Max и письмо на почту.</div>
<?php endif; ?>
<?php foreach ($zayavki as $z): ?>
  <article class="z" id="z<?= (int)$z['n'] ?>">
    <div class="z-top">
      <span class="z-n">№ <?= (int)$z['n'] ?></span>
      <span class="z-tag"><?= $e($z['forma'] ?? 'Заказ') ?></span>
      <span class="z-date"><?= $e($z['data']) ?></span>
    </div>
    <dl>
<?php foreach (($z['polya'] ?? []) as $k => $v): ?>
      <dt><?= $e($k) ?></dt>
      <dd><?php if ($k === 'Телефон' || $k === 'Телефон получателя'): ?><a href="tel:<?= $e(preg_replace('/[^\d+]/', '', $v)) ?>"><?= $e($v) ?></a><?php else: ?><?= nl2br($e($v)) ?><?php endif; ?></dd>
<?php endforeach; ?>
    </dl>
<?php if (!empty($z['fayly'])): ?>
    <div class="files">
<?php foreach ($z['fayly'] as $f): ?>
      <a href="?f=<?= (int)$z['n'] ?>/<?= $e($f['f']) ?>" target="_blank" rel="noopener"><?= $e($f['orig'] ?: $f['f']) ?></a>
<?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if (!empty($z['stranica'])): ?>
    <div class="page">Страница: <?= $e($z['stranica']) ?></div>
<?php endif; ?>
  </article>
<?php endforeach; ?>
</div>
</body>
</html>
