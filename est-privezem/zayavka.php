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

// Не больше 5 заказов за 10 минут с одного адреса
$ipKey = $priv . '/limit-' . substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . $saytName), 0, 16);
$now = time();
$hits = array_filter(is_readable($ipKey) ? array_map('intval', file($ipKey)) : [], fn($t) => $t > $now - 600);
if (count($hits) >= 5) otvet(429, ['ok' => false, 'err' => 'limit']);
$hits[] = $now;
file_put_contents($ipKey, implode("\n", $hits));

$s = static fn($v) => trim(mb_substr(str_replace(["\r", "\0"], '', (string)$v), 0, 4000));
$name  = $s($_POST['name'] ?? '');
$phone = $s($_POST['phone'] ?? '');
if ($name === '' || strlen(preg_replace('/\D/', '', $phone)) < 10) otvet(400, ['ok' => false, 'err' => 'fields']);
if (($_POST['consent'] ?? '') === '') otvet(400, ['ok' => false, 'err' => 'consent']);
if ($s($_POST['sostav'] ?? '') === '') otvet(400, ['ok' => false, 'err' => 'empty']);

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

// Дальше — копии. Заказ уже сохранён, поэтому даже если уведомление не дошло, он не потеряется.
$sayt    = rtrim((string)($cfg['site_url'] ?? ''), '/');
$ssylka  = $sayt . '/zayavki/#z' . $n;
$zhurnal = static function (string $t) use ($priv) {
    file_put_contents($priv . '/notify.log', date('Y-m-d H:i:s') . ' ' . $t . "\n", FILE_APPEND);
};
$polnyTekst = "Новый заказ № $n\n$data\n";
foreach ($polya as $k => $v) $polnyTekst .= ($k === 'Состав заказа' ? "\n$k:\n$v" : "\n$k: $v");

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

// Max: заказ целиком каждому получателю (владелец, курьеры). max_user — ID через запятую, max_chat — ID группового чата.
// Max — российский сервис, данные не уходят за границу (политика, п. 5.3 и 6.4).
// У api2 сертификат Минцифры: russian_trusted_root_ca.pem в закрытой папке.
if (!empty($cfg['max_token'])) {
    $komuMax = [];
    foreach (array_filter(array_map('trim', explode(',', (string)($cfg['max_user'] ?? '')))) as $u) $komuMax[] = 'user_id=' . rawurlencode($u);
    foreach (array_filter(array_map('trim', explode(',', (string)($cfg['max_chat'] ?? '')))) as $c) $komuMax[] = 'chat_id=' . rawurlencode($c);
    $ca = $priv . '/russian_trusted_root_ca.pem';
    $tekst = mb_substr('🛒 ' . $polnyTekst, 0, 3800) . "\n\nВсе заказы: $ssylka";
    foreach ($komuMax as $i => $to) {
        if ($i > 0) usleep(600000);  // Max: не чаще 2 сообщений в секунду
        $ok = false;
        foreach ([['https://platform-api2.max.ru', is_readable($ca) ? $ca : null], ['https://platform-api.max.ru', null]] as [$base, $caFile]) {
            if ($base === 'https://platform-api2.max.ru' && !$caFile) continue;
            $c = curl_init($base . '/messages?' . $to);
            $opt = [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12,
                CURLOPT_HTTPHEADER => ['Authorization: ' . $cfg['max_token'], 'Content-Type: application/json'],
                CURLOPT_POSTFIELDS => json_encode(['text' => $tekst], JSON_UNESCAPED_UNICODE)];
            if ($caFile) $opt[CURLOPT_CAINFO] = $caFile;
            curl_setopt_array($c, $opt);
            $r = curl_exec($c);
            $kod = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
            curl_close($c);
            $ok = $kod === 200;
            if ($ok) break;
            $zhurnal("max $to $base HTTP $kod " . mb_substr((string)$r, 0, 200));
        }
        $zhurnal("max $to zakaz $n " . ($ok ? 'ok' : 'FAIL'));
    }
}

otvet(200, ['ok' => true, 'n' => $n]);
