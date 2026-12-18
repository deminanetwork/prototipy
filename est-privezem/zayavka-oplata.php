<?php
// Оплата картой на сайте через интернет-эквайринг Т-Банка (API v2).
// Используется в zayavka.php (новый заказ), oplata-snova.php (повторная попытка) и oplata-bank.php (уведомления банка).
// Данные терминала — в tbank.json в закрытой папке (заполняет владелец на странице /zayavki/oplata.php).
// Сам этот файл секретов не содержит.
declare(strict_types=1);

if (!function_exists('tbankCfg')) {

    // Настройки терминала. Пустой массив — оплата картой выключена (заказ принимается как раньше).
    function tbankCfg(string $priv, bool $dazheVyklyuchena = false): array
    {
        $f = $priv . '/tbank.json';
        $c = is_readable($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
        $c += ['terminal' => '', 'password' => '', 'taxation' => 'usn_income', 'tax' => 'none', 'ffd' => '1.2',  // 18.12.2026: УСН «доходы», без НДС, чеки через Т-Чеки (ФФД 1.2 — сверить в Т-Бизнесе)
               
               'sposob' => 'full_prepayment', 'vklyucheno' => false, 'api' => 'https://securepay.tinkoff.ru/v2'];
        if ($dazheVyklyuchena) return $c;
        return ($c['vklyucheno'] && $c['terminal'] !== '' && $c['password'] !== '') ? $c : [];
    }

    // Подпись запроса и уведомления: корневые простые поля + Password, по алфавиту ключей, значения подряд, SHA-256.
    // Вложенные объекты (Receipt, DATA) и сам Token не участвуют; true/false — строками "true"/"false".
    function tbankToken(array $d, string $password): string
    {
        $p = [];
        foreach ($d as $k => $v) {
            if ($k === 'Token' || $v === null || is_array($v)) continue;
            $p[$k] = is_bool($v) ? ($v ? 'true' : 'false') : (string)$v;
        }
        $p['Password'] = $password;
        ksort($p, SORT_STRING);
        return hash('sha256', implode('', $p));
    }

    // Запрос к банку. Сертификат банка выдан российским удостоверяющим центром: если хостинг ему не доверяет,
    // повторяем с корневым сертификатом Минцифры из закрытой папки (тот же файл, что для Max).
    function tbankZapros(array $c, string $priv, string $metod, array $telo): array
    {
        $telo['TerminalKey'] = $c['terminal'];
        $telo['Token'] = tbankToken($telo, $c['password']);
        $ca = $priv . '/russian_trusted_root_ca.pem';
        $kod = 0; $r = ''; $oshibka = '';
        foreach ([null, is_readable($ca) ? $ca : false] as $caFile) {
            if ($caFile === false) break;
            $h = curl_init(rtrim($c['api'], '/') . '/' . $metod);
            $opt = [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 20,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_POSTFIELDS => json_encode($telo, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)];
            if ($caFile) $opt[CURLOPT_CAINFO] = $caFile;
            curl_setopt_array($h, $opt);
            $r = (string)curl_exec($h);
            $kod = (int)curl_getinfo($h, CURLINFO_HTTP_CODE);
            $oshibka = curl_error($h);
            $ssl = in_array(curl_errno($h), [35, 51, 58, 60, 77], true);
            curl_close($h);
            if (!$ssl) break;
        }
        $j = json_decode($r, true);
        return is_array($j) ? $j : ['Success' => false, 'ErrorCode' => 'HTTP' . $kod, 'Message' => $oshibka ?: mb_substr($r, 0, 200)];
    }

    // Состав заказа → чек 54-ФЗ. Товары — «товар», доставка — «услуга». Сумма строк = сумма платежа.
    function tbankChek(array $c, array $raschet, string $email): array
    {
        $items = [];
        foreach ($raschet['chek'] as $it) {
            $price = $it['price'] * 100;
            $row = ['Name' => mb_substr($it['name'], 0, 128), 'Price' => $price, 'Quantity' => (float)$it['q'],
                    'Amount' => (int)round($price * $it['q']), 'Tax' => $c['tax'],
                    'PaymentMethod' => $c['sposob'], 'PaymentObject' => 'commodity'];
            if ($c['ffd'] === '1.2') $row['MeasurementUnit'] = $it['kg'] ? 'кг' : 'шт';
            $items[] = $row;
        }
        if ($raschet['del'] > 0) {
            $row = ['Name' => 'Доставка', 'Price' => $raschet['del'] * 100, 'Quantity' => 1.0, 'Amount' => $raschet['del'] * 100,
                    'Tax' => $c['tax'], 'PaymentMethod' => $c['sposob'], 'PaymentObject' => 'service'];
            if ($c['ffd'] === '1.2') $row['MeasurementUnit'] = 'шт';
            $items[] = $row;
        }
        $chek = ['Email' => $email, 'Taxation' => $c['taxation'], 'Items' => $items];
        if ($c['ffd'] === '1.2') $chek['FfdVersion'] = '1.2';
        return $chek;
    }

    // Оплаты заказов: { "12": {"order":"12-20261218153000","payment":"123","status":"CONFIRMED","summa":125000,...} }
    function oplataZapis(string $priv, int $n, array $d): array
    {
        $fh = fopen($priv . '/oplaty.json', 'c+');
        flock($fh, LOCK_EX);
        $cur = json_decode((string)stream_get_contents($fh), true) ?: [];
        $cur[(string)$n] = array_merge($cur[(string)$n] ?? [], $d);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($cur, JSON_UNESCAPED_UNICODE));
        flock($fh, LOCK_UN);
        fclose($fh);
        return $cur[(string)$n];
    }

    function oplaty(string $priv): array
    {
        return is_readable($priv . '/oplaty.json') ? (json_decode((string)file_get_contents($priv . '/oplaty.json'), true) ?: []) : [];
    }

    // Ключ для ссылки «оплатить ещё раз»: без него чужой заказ не открыть
    function oplataKlyuch(string $priv, int $n): string
    {
        $f = $priv . '/oplata-sol.txt';
        if (!is_readable($f)) file_put_contents($f, bin2hex(random_bytes(24)));
        return substr(hash_hmac('sha256', 'oplata-' . $n, trim((string)file_get_contents($f))), 0, 24);
    }

    function saytAdres(array $cfg): string
    {
        $u = rtrim((string)($cfg['site_url'] ?? ''), '/');
        if ($u !== '') return $u;
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    // Создать платёж в банке. Возвращает ['url' => ссылка на страницу оплаты] или ['err' => текст].
    // $init — сохранённые сумма и чек (при повторной попытке), иначе собираются из $raschet.
    function oplataSozdat(array $c, array $cfg, string $priv, int $n, ?array $raschet, string $email): array
    {
        $prev = oplaty($priv)[(string)$n] ?? [];
        if ($raschet) { $summa = $raschet['itogo'] * 100; $chek = tbankChek($c, $raschet, $email); }
        else { $summa = (int)($prev['summa'] ?? 0); $chek = $prev['chek'] ?? null; }
        if ($summa <= 0 || !$chek) return ['err' => 'нет данных заказа'];
        $sayt = saytAdres($cfg);
        $order = $n . '-' . (new DateTime('now', new DateTimeZone('Europe/Saratov')))->format('ymdHis');
        $telo = ['Amount' => $summa, 'OrderId' => $order, 'Description' => 'Заказ № ' . $n . ' — ' . ($cfg['site_name'] ?? 'есть привезём'),
                 'PayType' => 'O', 'Language' => 'ru',
                 'NotificationURL' => $sayt . '/oplata-bank.php',
                 'SuccessURL' => $sayt . '/success.html?n=' . $n . '&pay=ok',
                 'FailURL' => $sayt . '/success.html?n=' . $n . '&pay=fail&k=' . oplataKlyuch($priv, $n),
                 'Receipt' => $chek];
        $r = tbankZapros($c, $priv, 'Init', $telo);
        $ok = !empty($r['Success']) && !empty($r['PaymentURL']);
        oplataZapis($priv, $n, ['order' => $order, 'payment' => (string)($r['PaymentId'] ?? ''), 'summa' => $summa, 'chek' => $chek,
            'status' => $ok ? 'NEW' : 'INIT_FAIL', 'url' => $ok ? (string)$r['PaymentURL'] : '', 'test' => str_ends_with((string)$c['terminal'], 'DEMO'),
            'vremya' => date('Y-m-d H:i:s')]);
        file_put_contents($priv . '/notify.log', date('Y-m-d H:i:s') . " oplata init zakaz $n " . ($ok ? 'ok' : 'FAIL ' . ($r['ErrorCode'] ?? '') . ' ' . mb_substr((string)($r['Message'] ?? '') . ' ' . ($r['Details'] ?? ''), 0, 200)) . "\n", FILE_APPEND);
        return $ok ? ['url' => (string)$r['PaymentURL']] : ['err' => (string)($r['Message'] ?? 'банк не ответил')];
    }

    // Сообщение в Max всем получателям заказов (владелец, курьеры)
    function maxVsem(array $cfg, string $priv, string $tekst): void
    {
        if (empty($cfg['max_token'])) return;
        require_once __DIR__ . '/zayavki-max.php';
        $komu = [];
        foreach (array_filter(array_map('trim', explode(',', (string)($cfg['max_user'] ?? '')))) as $u) $komu[] = 'user_id=' . rawurlencode($u);
        foreach (array_filter(array_map('trim', explode(',', (string)($cfg['max_chat'] ?? '')))) as $ch) $komu[] = 'chat_id=' . rawurlencode($ch);
        foreach ($komu as $i => $to) {
            if ($i > 0) usleep(600000);
            [$kod] = maxZapros($cfg, $priv, 'POST', '/messages?' . $to, ['text' => $tekst]);
            file_put_contents($priv . '/notify.log', date('Y-m-d H:i:s') . " max $to oplata " . ($kod === 200 ? 'ok' : "FAIL HTTP $kod") . "\n", FILE_APPEND);
        }
    }
}
