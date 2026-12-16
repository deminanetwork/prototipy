<?php
/* Оболочка кабинета: сама страница пустая, всё рисует assets/admin.js по ответам api.php. */
declare(strict_types=1);
require __DIR__ . '/lib/boot.php';
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
$v = SHOP_ENGINE . '-' . max((int)@filemtime(__DIR__ . '/assets/admin.js'), (int)@filemtime(__DIR__ . '/assets/admin.css'));
$name = htmlspecialchars((string)cfg('name', 'Магазин'), ENT_QUOTES);
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>Кабинет — <?= $name ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Golos+Text:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/admin.css?v=<?= $v ?>">
</head>
<body>
<div id="app" class="boot">Загружаю кабинет…</div>
<script src="assets/admin.js?v=<?= $v ?>"></script>
</body>
</html>
