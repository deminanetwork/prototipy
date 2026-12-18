<?php
// «Оплатить ещё раз»: если оплата не прошла, создаём новый платёж по тому же заказу (та же сумма и чек)
// и отправляем покупателя на страницу банка. Ссылка работает только с ключом заказа (k).
declare(strict_types=1);
require __DIR__ . '/zayavka-oplata.php';
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
umask(0077);

$priv = require __DIR__ . '/zayavki-put.php';
$cfg  = is_readable($priv . '/config.php') ? require $priv . '/config.php' : [];
$n = (int)($_GET['n'] ?? 0);
$k = (string)($_GET['k'] ?? '');
$c = tbankCfg($priv);
$o = oplaty($priv)[(string)$n] ?? null;
$nazad = 'success.html?n=' . $n;

if ($n < 1 || !$c || !$o || !hash_equals(oplataKlyuch($priv, $n), $k)) { header('Location: ' . $nazad . '&pay=net', true, 303); exit; }
if (($o['status'] ?? '') === 'CONFIRMED') { header('Location: ' . $nazad . '&pay=ok', true, 303); exit; }

// Не чаще раза в 20 секунд на заказ — от случайных двойных нажатий
if (!empty($o['vremya']) && time() - strtotime((string)$o['vremya']) < 20 && ($o['status'] ?? '') === 'NEW' && !empty($o['url'])) {
    header('Location: ' . $o['url'], true, 303); exit;
}
$r = oplataSozdat($c, $cfg, $priv, $n, null, '');
if (isset($r['url'])) { oplataZapis($priv, $n, ['url' => $r['url']]); header('Location: ' . $r['url'], true, 303); exit; }
header('Location: ' . $nazad . '&pay=err&k=' . rawurlencode($k), true, 303);
