<?php
/* Отдаёт каталог (js/data.js) так, чтобы браузер не держал старые цены: сервер reg.ru кэширует .js на 45 дней,
   а здесь браузер каждый раз сверяется и, если кабинет ничего не менял, получает короткий ответ «без изменений». */
$f = __DIR__ . '/data.js';
$t = @filemtime($f);
if (!$t) { http_response_code(404); exit; }
$etag = '"' . $t . '-' . filesize($f) . '"';
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache');
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');
if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
readfile($f);
