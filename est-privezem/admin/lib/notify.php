<?php
/* Уведомления о заказе. В мессенджер — только номер, состав и сумма, без имени и телефона: Telegram — иностранный
   сервис, персональные данные туда не отправляем (152-ФЗ). Полный заказ — письмом на почту магазина. */
declare(strict_types=1);

function rub(int $n): string
{
    return number_format($n, 0, ',', ' ') . ' ₽';
}

function order_lines(array $o): string
{
    $out = [];
    foreach ($o['items'] as $it) {
        $out[] = '• ' . $it['name'] . ($it['color'] ? ', ' . mb_strtolower($it['color']) : '') . ($it['size'] ? ', ' . $it['size'] : '')
            . ($it['qty'] > 1 ? ' × ' . $it['qty'] : '') . ' — ' . rub((int)$it['sum']);
    }
    return implode("\n", $out);
}

/* Уведомление в Telegram с разметкой: жирный номер, товары, итог, ссылка на заказ. По умолчанию без персональных данных
   (Telegram — иностранный сервис). Какие поля заказа добавить — решает сайт в cfg('tg_fields'); если там имя, телефон,
   адрес — об этом должно быть сказано в политике обработки данных магазина */
function order_tg_html(array $o): string
{
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $out = ['🛍 <b>Новый заказ ' . $h($o['num']) . '</b>', ''];
    foreach ($o['items'] as $it) {
        $meta = array_values(array_filter([$it['color'] ? mb_strtolower((string)$it['color']) : null, $it['size'] ?: null,
            $it['qty'] > 1 ? $it['qty'] . ' шт.' : null]));
        $out[] = '<b>' . $h($it['name']) . '</b>';
        $out[] = ($meta ? $h(implode(' · ', $meta)) . ' — ' : '') . rub((int)$it['sum']);
        $out[] = '';
    }
    $t = $o['totals'];
    foreach ($t['discounts'] ?? [] as $d) $out[] = $h($d[0]) . ': −' . rub((int)$d[1]);
    $out[] = '💰 <b>Итого: ' . rub((int)$t['total']) . '</b>';
    foreach ($t['extras'] ?? [] as $x) $out[] = '🎁 ' . $h($x);
    $info = [];
    $want = cfg('tg_fields', []);
    foreach (cfg('order_fields', []) as $f) {
        if (!in_array($f['key'], $want, true)) continue;
        $v = $o['fields'][$f['key']] ?? null;
        if ($v === null || $v === '' || is_bool($v)) continue;
        foreach ($f['options'] ?? [] as $op) if ((string)$op[0] === (string)$v) $v = $op[1];
        $info[] = $h($f['label']) . ': <b>' . $h($v) . '</b>';
    }
    if ($info) { $out[] = ''; $out[] = '👤 <b>Покупатель</b>'; array_push($out, ...$info); }
    if (admin_url()) { $out[] = ''; $out[] = '<a href="' . $h(admin_url() . '#/orders/' . $o['num']) . '">Открыть заказ в кабинете →</a>'; }
    return implode("\n", $out);
}

function admin_url(): string
{
    $base = rtrim((string)cfg('site_url', ''), '/');
    return $base ? $base . '/admin/' : '';
}

function notify_new_order(array $o): void
{
    $s = store_read('settings.json', []);
    $n = $s['notify'] ?? [];
    $short = 'Новый заказ ' . $o['num'] . "\n" . order_lines($o) . "\nИтого: " . rub((int)$o['totals']['total'])
        . (admin_url() ? "\n" . admin_url() . '#/orders/' . $o['num'] : '');
    if (!empty($n['tg_token'])) {
        $html = order_tg_html($o);
        foreach (notify_chats((string)($n['tg_chat'] ?? '')) as $chat) {
            // если Telegram не примет разметку — то же самое обычным текстом
            if (!notify_telegram((string)$n['tg_token'], $chat, $html, true)) notify_telegram((string)$n['tg_token'], $chat, $short);
        }
    }
    if (!empty($n['email'])) {
        $lines = [$short, ''];
        foreach (cfg('order_fields', []) as $f) {
            $v = $o['fields'][$f['key']] ?? null;
            if ($v !== null && $v !== '' && $v !== false) $lines[] = $f['label'] . ': ' . (is_bool($v) ? 'да' : $v);
        }
        if (!empty($o['promo'])) $lines[] = 'Промокод: ' . $o['promo'];
        notify_email((string)$n['email'], 'Заказ ' . $o['num'] . ' — ' . cfg('name', 'магазин'), implode("\n", $lines));
    }
}

/* ID чатов в настройках — через запятую: владелец, менеджер. Можно один ID */
function notify_chats(string $list): array
{
    return preg_split('~[\s,;]+~', trim($list), -1, PREG_SPLIT_NO_EMPTY) ?: [];
}

function notify_telegram(string $token, string $chat, string $text, bool $html = false): bool
{
    $post = ['chat_id' => $chat, 'text' => $text, 'disable_web_page_preview' => 'true'];
    if ($html) $post['parse_mode'] = 'HTML';
    // на некоторых хостингах до Telegram доходит только IPv6, а по IPv4 соединение висит — сначала IPv6, без него обычным путём
    foreach ([CURL_IPRESOLVE_V6, CURL_IPRESOLVE_WHATEVER] as $ipr) {
        $ch = curl_init('https://api.telegram.org/bot' . $token . '/sendMessage');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8,
            CURLOPT_IPRESOLVE => $ipr, CURLOPT_POSTFIELDS => $post]);
        $r = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);   // curl_close() не нужен с PHP 8.0, а в 8.5 он устарел и сыплет предупреждениями
        if ($code !== 0) break;
    }
    if ($code !== 200) notify_log('telegram ' . $chat . ' ' . $code . ' ' . substr((string)$r, 0, 200));
    return $code === 200;
}

/* Подтверждение покупателю: если в конфиге есть customer_email_key и покупатель оставил почту.
   Текст письма — site_customer_email($o) в адаптере сайта (свой тон и контакты магазина), иначе простой общий.
   Ответ на письмо уходит на почту магазина из настроек. */
function notify_customer(array $o): void
{
    $key = cfg('customer_email_key');
    $to = $key ? trim((string)($o['fields'][$key] ?? '')) : '';
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return;
    if (function_exists('site_customer_email')) {
        [$subject, $text] = site_customer_email($o);
    } else {
        $subject = 'Заказ ' . $o['num'] . ' — ' . cfg('name', 'магазин');
        $text = 'Спасибо! Заказ ' . $o['num'] . " принят.\n\n" . order_lines($o) . "\nИтого: " . rub((int)$o['totals']['total'])
            . "\n\nМы свяжемся с вами, чтобы подтвердить заказ.";
    }
    $shop = (string)(store_read('settings.json', [])['notify']['email'] ?? '');
    notify_email($to, $subject, $text, filter_var($shop, FILTER_VALIDATE_EMAIL) ? $shop : null);
}

function notify_email(string $to, string $subject, string $text, ?string $replyTo = null): void
{
    $host = parse_url((string)cfg('site_url', ''), PHP_URL_HOST) ?: 'localhost';
    $headers = "From: =?UTF-8?B?" . base64_encode((string)cfg('name', 'Магазин')) . "?= <noreply@{$host}>\r\n"
        . ($replyTo ? "Reply-To: {$replyTo}\r\n" : '')
        . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $text, $headers);
    if (!$ok) notify_log('mail не отправилось на ' . $to);
}

function notify_log(string $line): void
{
    $dir = DATA_DIR . '/log';
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    file_put_contents($dir . '/notify.log', date('c') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
}
