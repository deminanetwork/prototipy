<?php
/* Связь кабинета с сайтом «есть привезём».
   site_publish — после любой правки в кабинете переписывает js/data.js, который читают все страницы сайта.
   ep_dlv, ep_contacts — условия доставки и контакты из «Настроек» с запасными значениями;
   ими же пользуется zayavka.php, когда пересчитывает заказ на сервере. */
declare(strict_types=1);

const EP_UNIT_U = ['pcs' => 'шт', 'pack' => 'уп', 'bunch' => 'пучок'];

function ep_time($v, string $def): string
{
    $v = trim((string)$v);
    return preg_match('~^([01]?\d|2[0-3]):[0-5]\d$~', $v) ? $v : $def;
}

function ep_dlv(array $s): array
{
    $site = $s['site'] ?? [];
    $num = fn($k, $d) => (isset($site[$k]) && $site[$k] !== null && $site[$k] !== '') ? max(0, (int)$site[$k]) : $d;
    return [
        'free' => $num('free', 2000), 'min' => $num('min', 900), 'jub' => $num('jub', 99), 'city' => $num('city', 199),
        'slots' => [
            ['from' => ep_time($site['s1from'] ?? '', '10:00'), 'to' => ep_time($site['s1to'] ?? '', '14:00'), 'until' => ep_time($site['s1until'] ?? '', '13:00')],
            ['from' => ep_time($site['s2from'] ?? '', '16:00'), 'to' => ep_time($site['s2to'] ?? '', '20:00'), 'until' => ep_time($site['s2until'] ?? '', '19:00')],
        ],
    ];
}

function ep_contacts(array $s): array
{
    $site = $s['site'] ?? [];
    $phone = trim((string)($site['phone'] ?? ''));
    $digits = preg_replace('~\D~', '', $phone);
    if (strlen($digits) !== 11) { $phone = '8 933 982-40-41'; $digits = '89339824041'; }
    return ['phone' => $phone, 'tel' => '+7' . substr($digits, 1),
            'open' => ep_time($site['open'] ?? '', '8:00'), 'close' => ep_time($site['close'] ?? '', '20:00')];
}

/* подпись под названием: страна · фасовка (так же, как было на сайте) */
function ep_sub(array $p): string
{
    $parts = [];
    if (!empty($p['origin'])) $parts[] = $p['origin'];
    $pack = trim((string)($p['pack'] ?? ''));
    $unit = $p['unit'] ?? 'kg';
    if ($unit === 'bunch') $parts[] = 'пучок' . ($pack !== '' ? ' ' . $pack : '');
    elseif ($unit === 'pack') $parts[] = 'упаковка' . ($pack !== '' ? ' ' . $pack : '');
    elseif ($pack !== '') $parts[] = ($unit === 'pcs' ? '1 шт ' : '') . $pack;
    return implode(' · ', $parts);
}

function site_publish(array $c, array $settings): void
{
    $hiddenCats = array_column(array_filter($c['cats'], fn($x) => !empty($x['hidden'])), 'id');
    $products = [];
    foreach ($c['products'] as $p) {
        if (!empty($p['hidden'])) continue;
        if (empty($p['cat']) || in_array($p['cat'], $hiddenCats, true)) continue;
        $unit = $p['unit'] ?? 'kg';
        $q = ['id' => $p['id'], 'name' => $p['name'] ?? '', 'origin' => $p['origin'] ?? '', 'cat' => $p['cat'],
              'price' => (int)($p['price'] ?? 0), 'unit' => $unit === 'kg' ? 'kg' : 'pcs', 'local' => !empty($p['local'])];
        if ($unit !== 'kg') $q['u'] = EP_UNIT_U[$unit] ?? 'шт';
        if (!empty($p['pack'])) $q['pack'] = $p['pack'];
        $q['sub'] = ep_sub($p);
        if (!empty($p['photo'])) $q['photo'] = $p['photo'];
        if (!empty($p['soldOut'])) $q['soldOut'] = true;
        if (!empty($p['home'])) $q['home'] = true;
        $products[] = $q;
    }
    $cats = [];
    foreach ($c['cats'] as $x) {
        if (!empty($x['hidden'])) continue;
        $cats[] = array_filter(['id' => $x['id'], 'name' => $x['name'], 'short' => $x['short'] ?? ''], fn($v) => $v !== '');
    }
    $data = ['products' => $products, 'cats' => $cats, 'dlv' => ep_dlv($settings), 'contacts' => ep_contacts($settings), 'v' => date('YmdHis')];
    $js = "/* Каталог магазина. Этот файл пишет кабинет (estprivezem.ru/admin/), руками не править: перезапишется при следующей правке. */\n"
        . 'window.SHOP=' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";\n";
    $f = SITE_ROOT . '/js/data.js';
    $tmp = $f . '.tmp' . bin2hex(random_bytes(3));
    if (file_put_contents($tmp, $js, LOCK_EX) === false) throw new RuntimeException('не удалось записать js/data.js');
    rename($tmp, $f);
}
