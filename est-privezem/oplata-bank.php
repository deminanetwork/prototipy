<?php
// Уведомления Т-Банка об оплате (NotificationURL). Банк присылает JSON на каждый шаг платежа.
// Проверяем подпись паролем терминала, сверяем сумму, отмечаем заказ и сообщаем в Max об оплате.
// Ответ «OK» — банк понял, что уведомление принято (иначе он будет присылать его повторно).
declare(strict_types=1);
require __DIR__ . '/zayavka-oplata.php';
header('X-Robots-Tag: noindex');
umask(0077);

$priv = require __DIR__ . '/zayavki-put.php';
$cfg  = is_readable($priv . '/config.php') ? require $priv . '/config.php' : [];
$c    = tbankCfg($priv, true);
$d    = json_decode((string)file_get_contents('php://input'), true);
$log  = static fn(string $t) => file_put_contents($priv . '/notify.log', date('Y-m-d H:i:s') . ' bank ' . $t . "\n", FILE_APPEND);

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_array($d)) { http_response_code(405); exit; }
if ($c['password'] === '' || ($d['TerminalKey'] ?? '') !== $c['terminal']
    || !hash_equals(tbankToken($d, $c['password']), (string)($d['Token'] ?? ''))) {
    $log('podpis FAIL order ' . preg_replace('/[^\w-]/', '', (string)($d['OrderId'] ?? '')));
    http_response_code(400);
    exit('bad token');
}

$n = (int)strtok((string)($d['OrderId'] ?? ''), '-');
$byl = oplaty($priv)[(string)$n] ?? null;
$status = preg_replace('/[^A-Z_0-9]/', '', (string)($d['Status'] ?? ''));
if (!$byl) { $log("zakaz $n order " . preg_replace('/[^\w-]/', '', (string)$d['OrderId']) . " $status — заказ не найден"); exit('OK'); }
// Уведомление о старой попытке оплаты этого заказа: учитываем, только если она всё же прошла
if (($byl['order'] ?? '') !== (string)$d['OrderId'] && $status !== 'CONFIRMED') { $log("zakaz $n $status — старая попытка, пропуск"); exit('OK'); }
if ($status === 'CONFIRMED' && (int)($d['Amount'] ?? 0) !== (int)$byl['summa']) {
    $log("zakaz $n CONFIRMED summa " . (int)$d['Amount'] . ' ≠ ' . (int)$byl['summa']);
}

$uzheOplachen = ($byl['status'] ?? '') === 'CONFIRMED';
// Не откатываем «оплачен» на промежуточные статусы, которые могут прийти позже по старой попытке
if (!($uzheOplachen && !in_array($status, ['REFUNDED', 'PARTIAL_REFUNDED', 'REVERSED'], true))) {
    oplataZapis($priv, $n, ['status' => $status, 'payment' => (string)($d['PaymentId'] ?? ''), 'order' => (string)$d['OrderId'],
        'oplacheno' => (int)($d['Amount'] ?? 0), 'karta' => preg_replace('/[^\d*]/', '', (string)($d['Pan'] ?? '')),
        'vremya' => date('Y-m-d H:i:s')]);
}
$log("zakaz $n $status " . (int)($d['Amount'] ?? 0));

$rub = static fn(int $kop) => number_format($kop / 100, 0, '', "\u{00A0}") . "\u{00A0}₽";
$test = str_ends_with($c['terminal'], 'DEMO') ? ' (тестовый терминал, деньги не списаны)' : '';
if ($status === 'CONFIRMED' && !$uzheOplachen) {
    maxVsem($cfg, $priv, "💳 Заказ № $n оплачен " . (($byl['vid'] ?? '') === 'qr' ? 'по QR-коду' : 'онлайн') . ': ' . $rub((int)$d['Amount']) . $test . "\nКассовый чек банк отправит покупателю на почту.");
} elseif ($status === 'REFUNDED' || $status === 'PARTIAL_REFUNDED') {
    maxVsem($cfg, $priv, "↩️ По заказу № $n оформлен возврат" . ($status === 'PARTIAL_REFUNDED' ? ' части суммы' : '') . $test . '.');
}
echo 'OK';
