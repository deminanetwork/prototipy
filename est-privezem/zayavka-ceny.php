<?php
/* Пересчёт заказа на сервере по каталогу кабинета (shop-data-estprivezem/catalog.json и settings.json).
   Сайт присылает только что и сколько: items = [{"id":"aiva","q":1.5}], zona = jub | city.
   Возвращает готовые строки для заказа или ['err' => код, 'msg' => текст для покупателя].
   Пустой массив — каталога кабинета нет (например, на компьютере без кабинета): тогда zayavka.php берёт данные формы. */
declare(strict_types=1);

function zakazRub(float $n): string { return number_format(round($n), 0, '', "\u{00A0}") . "\u{00A0}₽"; }

function zakazRaschet(string $itemsJson, string $zona): array
{
    $shop = require __DIR__ . '/shop-config.php';
    $dd = (string)$shop['data_dir'];
    if ($dd === '' || $dd[0] !== '/') $dd = __DIR__ . '/' . $dd;
    $cat = is_readable($dd . '/catalog.json') ? json_decode((string)file_get_contents($dd . '/catalog.json'), true) : null;
    if (!is_array($cat) || empty($cat['products'])) return [];
    $set = is_readable($dd . '/settings.json') ? (json_decode((string)file_get_contents($dd . '/settings.json'), true) ?: []) : [];
    require_once __DIR__ . '/shop-adapter.php';
    $dlv = ep_dlv($set);

    $items = json_decode($itemsJson, true);
    if (!is_array($items) || !$items) return ['err' => 'empty', 'msg' => 'Корзина пустая'];
    $byId = [];
    foreach ($cat['products'] as $p) $byId[$p['id']] = $p;
    $hiddenCats = array_column(array_filter($cat['cats'] ?? [], fn($c) => !empty($c['hidden'])), 'id');
    $short = ['pcs' => 'шт', 'bunch' => 'пуч.', 'pack' => 'уп.'];

    $lines = []; $sum = 0; $chek = [];
    foreach (array_slice($items, 0, 60) as $it) {
        $p = $byId[(string)($it['id'] ?? '')] ?? null;
        if (!$p || !empty($p['hidden']) || in_array($p['cat'] ?? '', $hiddenCats, true))
            return ['err' => 'tovar', 'msg' => 'Одного из товаров больше нет в продаже. Обновите страницу корзины и проверьте заказ'];
        if (!empty($p['soldOut']))
            return ['err' => 'tovar', 'msg' => $p['name'] . ' — сейчас нет в наличии. Уберите товар из корзины'];
        $kg = ($p['unit'] ?? 'kg') === 'kg';
        $q = (float)($it['q'] ?? 0);
        $q = $kg ? round($q * 2) / 2 : round($q);
        if ($q <= 0 || $q > 100) return ['err' => 'tovar', 'msg' => 'Проверьте количество: ' . $p['name']];
        $line = (int)$p['price'] * $q;
        $sum += $line;
        $qt = $kg ? str_replace('.', ',', (string)$q) . ' кг' : (int)$q . ' ' . ($short[$p['unit']] ?? 'шт');
        $lines[] = '• ' . $p['name'] . ' · ' . $qt . ' — ' . zakazRub($line);
        $chek[] = ['name' => (string)$p['name'], 'price' => (int)$p['price'], 'q' => $q, 'kg' => $kg];  // для кассового чека при оплате картой
    }
    if ($sum < $dlv['min']) return ['err' => 'min', 'msg' => 'Минимальный заказ — от ' . zakazRub($dlv['min']) . ' за товары'];
    $zony = ['jub' => ['Юбилейный', $dlv['jub']], 'city' => ['Другой район Саратова', $dlv['city']]];
    [$zName, $zPrice] = $zony[$zona] ?? $zony['city'];
    $del = $sum >= $dlv['free'] ? 0 : $zPrice;
    return ['sostav' => implode("\n", $lines), 'dostavka' => $zName . ', ' . ($del ? zakazRub($del) : 'бесплатно'), 'summa' => zakazRub($sum + $del),
            'chek' => $chek, 'del' => (int)$del, 'itogo' => (int)($sum + $del)];
}
