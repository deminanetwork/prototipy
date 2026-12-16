<?php
// Приём событий от бота Max (webhook): нажатия кнопок «Выполнен» / «Отменён» под заказом и «Начать» в боте.
// Max присылает сюда запросы с секретом в заголовке X-Max-Bot-Api-Secret (max_secret в config.php).
// Отметку ставят только получатели из config.php (max_user) — чужой человек, даже если найдёт бота, ничего не изменит.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
umask(0077);

$priv = require __DIR__ . '/zayavki-put.php';
$cfg  = is_readable($priv . '/config.php') ? require $priv . '/config.php' : [];
require_once __DIR__ . '/zayavki-max.php';

$zhurnal = static function (string $t) use ($priv) {
    file_put_contents($priv . '/notify.log', date('Y-m-d H:i:s') . ' ' . $t . "\n", FILE_APPEND);
};

$sekret = (string)($cfg['max_secret'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $sekret === ''
    || !hash_equals($sekret, (string)($_SERVER['HTTP_X_MAX_BOT_API_SECRET'] ?? ''))) {
    http_response_code(404);
    exit;
}

$u = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($u)) { echo '{}'; exit; }
$tip = (string)($u['update_type'] ?? '');

// Кто нажал «Начать» — записываем, чтобы потом добавить человека в получатели (курьер)
if ($tip === 'bot_started') {
    $kto = $u['user'] ?? [];
    $zhurnal('bot_started user_id=' . (int)($kto['user_id'] ?? 0) . ' ' . trim(($kto['first_name'] ?? '') . ' ' . ($kto['last_name'] ?? '')));
    echo '{}';
    exit;
}

if ($tip !== 'message_callback') { echo '{}'; exit; }

$cb   = $u['callback'] ?? [];
$kto  = $cb['user'] ?? ($u['user'] ?? []);
$uid  = (string)($kto['user_id'] ?? '');
$imya = trim(($kto['first_name'] ?? '') . ' ' . ($kto['last_name'] ?? ''));
$cbId = (string)($cb['callback_id'] ?? '');
$svoi = array_filter(array_map('trim', explode(',', (string)($cfg['max_user'] ?? ''))));

if (!preg_match('/^(done|cancel|new):(\d+)$/', (string)($cb['payload'] ?? ''), $m) || $cbId === '') { echo '{}'; exit; }
[, $st, $n] = $m;
$n = (int)$n;

if (!in_array($uid, $svoi, true)) {
    $zhurnal("callback CHUZHOY user_id=$uid zakaz $n $st");
    echo '{}';
    exit;
}

zakazStatus($priv, $n, $st);

// Меняем сообщение: тот же заказ, внизу — кто и когда отметил, кнопки показывают текущую отметку
$tekst = (string)($u['message']['body']['text'] ?? '');
$tekst = preg_replace("/\n\n(✅|❌|↩️) [^\n]*$/u", '', $tekst);
$kogda = (new DateTime('now', new DateTimeZone('Europe/Saratov')))->format('d.m H:i');
$metka = ['done' => '✅ Выполнен', 'cancel' => '❌ Отменён', 'new' => '↩️ Отметка снята'][$st];
$tekst = mb_substr($tekst, 0, 3850) . "\n\n$metka — $imya, $kogda";

[$kod, $r] = maxZapros($cfg, $priv, 'POST', '/answers?callback_id=' . rawurlencode($cbId),
    ['message' => ['text' => $tekst, 'attachments' => maxKnopki($n, $st === 'new' ? '' : $st)]]);
$zhurnal("callback user_id=$uid zakaz $n $st " . ($kod === 200 ? 'ok' : "answer FAIL HTTP $kod " . mb_substr($r, 0, 200)));

echo '{}';
