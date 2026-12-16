<?php
/* Заказы: каждый заказ — отдельный файл orders/<год>/<номер>.json, плюс общий список orders/index.json для кабинета.
   Цены и скидки сервер считает сам по каталогу — цифрам из браузера не верим. */
declare(strict_types=1);

const DEFAULT_STATUSES = [
    ['new', 'Новый'], ['confirmed', 'Подтверждён'], ['paid', 'Оплачен'], ['shipped', 'Отправлен'],
    ['done', 'Получен'], ['canceled', 'Отменён'],
];

function statuses(): array
{
    return cfg('statuses', DEFAULT_STATUSES);
}

function next_order_num(): string
{
    $c = store_update('orders/counter.json', fn($c) => ['n' => (int)($c['n'] ?? 0) + 1], []);
    return cfg('order_prefix', 'Z') . '-' . str_pad((string)$c['n'], 4, '0', STR_PAD_LEFT);
}

function order_file(string $num, ?string $created = null): ?string
{
    if (!preg_match('~^[A-Z]{1,4}-\d{1,8}$~', $num)) return null;
    if ($created) return 'orders/' . substr($created, 0, 4) . '/' . $num . '.json';
    foreach (store_read('orders/index.json', []) as $s) if ($s['num'] === $num) return 'orders/' . substr($s['created'], 0, 4) . '/' . $num . '.json';
    return null;
}

/* ---------- позиция заказа: товар, цвет, размер, наличие ---------- */

function resolve_item(array $cat, array $in): array
{
    if (function_exists('site_resolve_item')) return site_resolve_item($cat, $in);
    $pc = cfg('product', []);
    $p = null;
    foreach ($cat['products'] as $x) if ($x['id'] === (string)($in['id'] ?? '')) $p = $x;
    if (!$p || !empty($p['hidden'])) throw new InvalidArgumentException('Товара больше нет в продаже — уберите его из корзины');
    $v = null;
    if (!empty($p['variants'])) {
        $v = $p['variants'][(int)($in['v'] ?? 0)] ?? null;
        if (!$v) throw new InvalidArgumentException('Нет такого цвета у «' . $p['name'] . '»');
    }
    $size = isset($in['size']) && $in['size'] !== '' ? (string)$in['size'] : null;
    $stock = $v['stock'] ?? $p['stock'] ?? null;
    $sizes = $p['sizes'] ?? (is_array($stock) ? array_keys($stock) : null);
    if ($sizes) {
        if ($size === null || !in_array($size, $sizes, true)) throw new InvalidArgumentException('Выберите размер для «' . $p['name'] . '»');
        if (is_array($stock) && array_key_exists($size, $stock) && !$stock[$size]) throw new InvalidArgumentException('Размера ' . $size . ' у «' . $p['name'] . '» сейчас нет');
    }
    $qty = max(1, min(20, (int)($in['qty'] ?? 1)));
    $price = (int)($p[$pc['priceKey'] ?? 'price'] ?? 0);
    return ['id' => $p['id'], 'v' => (int)($in['v'] ?? 0), 'name' => str_replace("\u{2060}", '', (string)$p[$pc['title'] ?? 'name']),
            'color' => $v['color'] ?? $p['color'] ?? null, 'size' => $size, 'qty' => $qty, 'price' => $price,
            'sum' => $price * $qty, 'cat' => $p[$pc['catKey'] ?? 'cat'] ?? null];
}

function order_totals(array $lines, array $cat, ?string $promo): array
{
    if (function_exists('site_totals')) return site_totals($lines, $cat, store_read('promos.json', []), $promo);
    $sub = array_sum(array_column($lines, 'sum'));
    return ['sub' => $sub, 'discounts' => [], 'total' => $sub, 'promo' => null, 'extras' => []];
}

function clean_order_fields(array $in): array
{
    $out = [];
    foreach (cfg('order_fields', []) as $f) {
        $v = $in[$f['key']] ?? null;
        $t = $f['type'] ?? 'text';
        if ($t === 'bool') $v = (bool)$v;
        else {
            $v = clean_text($v, (int)($f['max'] ?? 500));
            if ($v !== null && $t === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Проверьте почту');
            if ($v !== null && $t === 'phone' && strlen(preg_replace('~\D~', '', $v)) < 10) throw new InvalidArgumentException('Проверьте телефон');
            if ($v !== null && !empty($f['options']) && !in_array($v, array_map(fn($o) => (string)$o[0], $f['options']), true)) $v = null;
        }
        if (!empty($f['required']) && ($v === null || $v === false)) throw new InvalidArgumentException('Заполните: ' . $f['label']);
        $out[$f['key']] = $v;
    }
    return $out;
}

function create_order(array $in): array
{
    $cat = store_read('catalog.json', []);
    $cat += ['products' => []];
    $items = array_slice((array)($in['items'] ?? []), 0, 50);
    if (!$items) throw new InvalidArgumentException('Корзина пустая');
    $lines = [];
    foreach ($items as $it) if (is_array($it)) $lines[] = resolve_item($cat, $it);
    $promo = clean_text($in['promo'] ?? null, 40);
    $fields = clean_order_fields((array)($in['fields'] ?? []));
    $totals = order_totals($lines, $cat, $promo);
    $num = next_order_num();
    $o = [
        'num' => $num, 'created' => now_iso(), 'status' => 'new', 'items' => $lines, 'totals' => $totals,
        'promo' => $totals['promo'] ?? null, 'promoTyped' => $promo, 'fields' => $fields,
        'history' => [['at' => now_iso(), 'status' => 'new', 'by' => 'сайт']], 'notes' => [], 'track' => null,
        'ip' => client_ip(),
    ];
    store_write(order_file($num, $o['created']), $o);
    store_update('orders/index.json', function ($idx) use ($o) {
        array_unshift($idx, order_summary($o));
        return $idx;
    }, []);
    if (!empty($totals['promo']) && function_exists('promo_used')) promo_used($totals['promo']);
    return $o;
}

function order_summary(array $o): array
{
    $nameKey = cfg('order_name_key', 'name');
    return ['num' => $o['num'], 'created' => $o['created'], 'status' => $o['status'], 'total' => (int)$o['totals']['total'],
            'name' => $o['fields'][$nameKey] ?? '', 'count' => array_sum(array_column($o['items'], 'qty')),
            'phone' => $o['fields']['phone'] ?? ''];
}

function list_orders(string $status = '', string $q = ''): array
{
    $idx = store_read('orders/index.json', []);
    $q = mb_strtolower(trim($q));
    $qd = preg_replace('~\D~', '', $q);
    return array_values(array_filter($idx, function ($s) use ($status, $q, $qd) {
        if ($status !== '' && $s['status'] !== $status) return false;
        if ($q === '') return true;
        return str_contains(mb_strtolower($s['num'] . ' ' . $s['name']), $q)
            || ($qd !== '' && strlen($qd) >= 3 && str_contains(preg_replace('~\D~', '', (string)$s['phone']), $qd));
    }));
}

function get_order(string $num): array
{
    $f = order_file($num);
    $o = $f ? store_read($f) : null;
    if (!$o) fail('Заказ не найден', 404);
    return $o;
}

function update_order(string $num, array $in, array $user): array
{
    $f = order_file($num);
    if (!$f) fail('Заказ не найден', 404);
    $ids = array_column(statuses(), 0);
    $o = store_update($f, function ($o) use ($in, $user, $ids) {
        if (!$o) fail('Заказ не найден', 404);
        $who = $user['name'] ?? $user['login'];
        if (isset($in['status']) && in_array($in['status'], $ids, true) && $in['status'] !== $o['status']) {
            $o['status'] = $in['status'];
            $o['history'][] = ['at' => now_iso(), 'status' => $in['status'], 'by' => $who];
        }
        if (array_key_exists('track', $in)) $o['track'] = clean_text($in['track'], 80);
        if (!empty($in['note']) && ($t = clean_text($in['note'], 2000))) $o['notes'][] = ['at' => now_iso(), 'by' => $who, 'text' => $t];
        return $o;
    }, null);
    store_update('orders/index.json', function ($idx) use ($o) {
        foreach ($idx as &$s) if ($s['num'] === $o['num']) $s = order_summary($o);
        return $idx;
    }, []);
    return $o;
}

// заказы в Excel (CSV с разделителем «;» — так его открывает русский Excel)
function orders_csv(): void
{
    $names = array_column(statuses(), 1, 0);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="orders-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $cols = cfg('order_fields', []);
    fputcsv($out, array_merge(['Номер', 'Дата', 'Статус', 'Состав', 'Сумма', 'Промокод'], array_column($cols, 'label')), ';', '"', '');
    foreach (store_read('orders/index.json', []) as $s) {
        $o = store_read(order_file($s['num'], $s['created']) ?? '', null);
        if (!$o) continue;
        $row = [$o['num'], date('d.m.Y H:i', strtotime($o['created'])), $names[$o['status']] ?? $o['status'],
            str_replace("\n", ' ', order_lines($o)), $o['totals']['total'], $o['promo'] ?? ''];
        foreach ($cols as $c) { $v = $o['fields'][$c['key']] ?? ''; $row[] = is_bool($v) ? ($v ? 'да' : 'нет') : $v; }
        fputcsv($out, $row, ';', '"', '');   // escape указан явно: в PHP 8.4+ без него предупреждение
    }
    exit;
}

// ограничение для формы заказа: не больше 10 заказов в час с одного адреса
function order_rate_ok(): bool
{
    $ip = client_ip();
    $ok = true;
    store_update('auth/order-rate.json', function ($r) use ($ip, &$ok) {
        $now = time();
        foreach ($r as $k => $ts) { $r[$k] = array_values(array_filter($ts, fn($t) => $t > $now - 3600)); if (!$r[$k]) unset($r[$k]); }
        $r[$ip] = $r[$ip] ?? [];
        if (count($r[$ip]) >= 10) $ok = false; else $r[$ip][] = $now;
        return $r;
    }, []);
    return $ok;
}
