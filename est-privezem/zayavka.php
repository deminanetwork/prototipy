<?php
// Приём заказов с сайта «есть привезём».
// Заказ сначала сохраняется здесь, на хостинге (в России), потом уходят копии:
// сообщение в Max (заказ целиком, владельцу и курьерам) и письмо на почту.
// Ключ бота, получатели и пароль списка — в config.php в закрытой папке вне сайта (zayavki-put.php).
declare(strict_types=1);

$NAZVANIYA = require __DIR__ . '/zayavki-polya.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
umask(0077);  // заказы и журнал — только для владельца хостинга

$priv = require __DIR__ . '/zayavki-put.php';
$cfg  = is_readable($priv . '/config.php') ? require $priv . '/config.php' : [];
$saytName = (string)($cfg['site_name'] ?? 'сайта');

function otvet(int $kod, array $d): never
{
    http_response_code($kod);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') otvet(405, ['ok' => false]);
if (!is_dir($priv) || !is_writable($priv)) otvet(500, ['ok' => false, 'err' => 'storage']);

// Ловушка для ботов: невидимое поле, человек его не заполняет
if (trim((string)($_POST['sayt'] ?? '')) !== '') otvet(200, ['ok' => true]);

$s = static fn($v) => trim(mb_substr(str_replace(["\r", "\0"], '', (string)$v), 0, 4000));
$name  = $s($_POST['name'] ?? '');
$phone = $s($_POST['phone'] ?? '');
if ($name === '' || strlen(preg_replace('/\D/', '', $phone)) < 10) otvet(400, ['ok' => false, 'err' => 'fields']);
if (($_POST['consent'] ?? '') === '') otvet(400, ['ok' => false, 'err' => 'consent']);
if ($s($_POST['sostav'] ?? '') === '' && ($_POST['items'] ?? '') === '') otvet(400, ['ok' => false, 'err' => 'empty']);

// Цены — с сервера, а не из браузера: состав, доставку и итог пересчитываем по каталогу из кабинета
// (папка данных кабинета, shop-config.php). Скрытые товары и «нет в наличии» не принимаем.
require __DIR__ . '/zayavka-ceny.php';
$raschet = zakazRaschet((string)($_POST['items'] ?? ''), (string)($_POST['zona'] ?? ''));
if (isset($raschet['err'])) otvet(400, ['ok' => false] + $raschet);
if ($raschet) { $_POST['sostav'] = $raschet['sostav']; $_POST['dostavka'] = $raschet['dostavka']; $_POST['summa'] = $raschet['summa']; }

// Не больше 5 заказов за 10 минут с одного адреса
$ipKey = $priv . '/limit-' . substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . $saytName), 0, 16);
$now = time();
$hits = array_filter(is_readable($ipKey) ? array_map('intval', file($ipKey)) : [], fn($t) => $t > $now - 600);
if (count($hits) >= 5) otvet(429, ['ok' => false, 'err' => 'limit']);
$hits[] = $now;
file_put_contents($ipKey, implode("\n", $hits));

$polya = [];
foreach ($NAZVANIYA as $k => $t) {
    $v = $_POST[$k] ?? '';
    $v = is_array($v) ? implode(', ', array_filter(array_map($s, $v))) : $s($v);
    if ($v !== '') $polya[$t] = $v;
}
$forma    = $s($_POST['forma'] ?? 'Заказ');
$stranica = $s($_POST['stranica'] ?? '');

// Номер заказа — под блокировкой, чтобы два одновременных не получили один номер
$baza = $priv . '/zayavki.jsonl';
$fh = fopen($baza, 'c+');
flock($fh, LOCK_EX);
$n = 0;
while (($line = fgets($fh)) !== false) {
    $z = json_decode($line, true);
    if (is_array($z) && ($z['n'] ?? 0) > $n) $n = (int)$z['n'];
}
$n++;

$data = (new DateTime('now', new DateTimeZone('Europe/Saratov')))->format('d.m.Y H:i');
$zap = ['n' => $n, 'data' => $data, 'forma' => $forma, 'stranica' => $stranica, 'polya' => $polya, 'fayly' => []];
fseek($fh, 0, SEEK_END);
fwrite($fh, json_encode($zap, JSON_UNESCAPED_UNICODE) . "\n");
fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);

// 18.12.2026: оплата картой на сайте (Т-Банк). Включается, когда владелец заполнил данные терминала
// на странице /zayavki/oplata.php. Платёж создаётся на сумму, пересчитанную сервером, с кассовым чеком.
// Если банк не ответил, заказ всё равно принят: покупатель увидит кнопку «Оплатить ещё раз».
$oplata = [];
if (($polya['Оплата'] ?? '') === 'Картой на сайте' && !empty($raschet['chek'])) {
    require_once __DIR__ . '/zayavka-oplata.php';
    $tb = tbankCfg($priv);
    if ($tb) $oplata = oplataSozdat($tb, $cfg, $priv, $n, $raschet, (string)($polya['Почта для чека'] ?? '')) + ['k' => oplataKlyuch($priv, $n)];
}

// 20.12.2026: оплата по QR при получении — код создаётся позже, на странице /zayavki/qr.php
$qrVybran = ($polya['Оплата'] ?? '') === 'По QR-коду при получении';
if ($qrVybran && !empty($raschet['chek'])) {
    require_once __DIR__ . '/zayavka-oplata.php';
    $tb = tbankCfg($priv);
    if ($tb) qrOzhidaet($tb, $priv, $n, $raschet, (string)($polya['Почта для чека'] ?? ''));
}

// Дальше — копии. Заказ уже сохранён, поэтому даже если уведомление не дошло, он не потеряется.
$sayt    = rtrim((string)($cfg['site_url'] ?? ''), '/');
$ssylka  = $sayt . '/zayavki/#z' . $n;
$zhurnal = static function (string $t) use ($priv) {
    file_put_contents($priv . '/notify.log', date('Y-m-d H:i:s') . ' ' . $t . "\n", FILE_APPEND);
};
$polnyTekst = "Новый заказ № $n\n$data\n";
foreach ($polya as $k => $v) $polnyTekst .= ($k === 'Состав заказа' ? "\n$k:\n$v" : "\n$k: $v");
if ($oplata) $polnyTekst .= isset($oplata['url']) ? "\n\n💳 Покупатель перешёл к оплате онлайн. Когда банк подтвердит оплату, придёт отдельное сообщение." : "\n\n⚠️ Страница оплаты не открылась. Покупателю предложено оплатить ещё раз; если не получится — позвоните ему.";
if ($qrVybran) $polnyTekst .= "\n\n📱 Оплата при получении. Открыть QR-код: $sayt/zayavki/qr.php?n=$n";

// Письмо: заказ целиком. Отправитель — адрес на домене сайта, иначе письмо уйдёт в спам
$komu = (string)($cfg['email_to'] ?? '');
if ($komu !== '') {
    $ot = (string)($cfg['email_from'] ?? ('zakaz@' . preg_replace('/^www\./', '', (string)parse_url($sayt, PHP_URL_HOST))));
    $zag = [
        'From: ' . mb_encode_mimeheader('Сайт ' . $saytName) . " <$ot>",
        'Content-Type: text/plain; charset=utf-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    $ok = mail($komu, mb_encode_mimeheader("Новый заказ № $n — $saytName"),
        $polnyTekst . "\n\nВсе заказы: $ssylka\n", implode("\r\n", $zag), '-f' . $ot);
    $zhurnal("mail zakaz $n " . ($ok ? 'ok' : 'FAIL'));
}

// Max: заказ целиком каждому получателю (владелец, курьеры) с кнопками «Выполнен» / «Отменён».
// max_user — ID через запятую, max_chat — ID группового чата. Нажатия кнопок принимает max-bot.php.
// Max — российский сервис, данные не уходят за границу (политика, п. 5.3 и 6.4).
if (!empty($cfg['max_token'])) {
    require_once __DIR__ . '/zayavki-max.php';
    $komuMax = [];
    foreach (array_filter(array_map('trim', explode(',', (string)($cfg['max_user'] ?? '')))) as $u) $komuMax[] = 'user_id=' . rawurlencode($u);
    foreach (array_filter(array_map('trim', explode(',', (string)($cfg['max_chat'] ?? '')))) as $c) $komuMax[] = 'chat_id=' . rawurlencode($c);
    $tekst = mb_substr('🛒 ' . $polnyTekst, 0, 3800) . "\n\nВсе заказы: $ssylka";
    foreach ($komuMax as $i => $to) {
        if ($i > 0) usleep(600000);  // Max: не чаще 2 сообщений в секунду
        [$kod, $r] = maxZapros($cfg, $priv, 'POST', '/messages?' . $to, ['text' => $tekst, 'attachments' => maxKnopki($n, '')]);
        $zhurnal("max $to zakaz $n " . ($kod === 200 ? 'ok' : "FAIL HTTP $kod " . mb_substr($r, 0, 200)));
    }
}

otvet(200, ['ok' => true, 'n' => $n] + ($oplata ? (isset($oplata['url']) ? ['pay_url' => $oplata['url']] : ['pay_err' => 1, 'k' => $oplata['k']]) : []));
