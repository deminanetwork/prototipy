<?php
/* Каталог: товары, разделы, линейки — в catalog.json. Форма товара и проверка полей строятся из описания
   в конфиге сайта (product.fields), поэтому один движок обслуживает магазины с разным устройством товара.
   После любого изменения вызывается site_publish() из адаптера сайта — он обновляет то, что читает витрина. */
declare(strict_types=1);

function catalog_get(): array
{
    $c = store_read('catalog.json', []);
    $c['cats'] = $c['cats'] ?? [];
    $c['lines'] = $c['lines'] ?? [];
    $c['products'] = $c['products'] ?? [];
    return $c;
}

function catalog_put(array $c, string $why): void
{
    store_backup('catalog.json');
    $c['updated'] = now_iso();
    $c['updatedWhy'] = $why;
    store_write('catalog.json', $c);
    catalog_publish($c);
}

function catalog_publish(?array $c = null): void
{
    $c = $c ?? catalog_get();
    if (function_exists('site_publish')) site_publish($c, store_read('settings.json', []));
}

/* ---------- проверка значений по типам полей ---------- */

function clean_text($v, int $max = 300): ?string
{
    if ($v === null) return null;
    $v = trim(preg_replace('~[\x00-\x08\x0B\x0C\x0E-\x1F]~u', '', (string)$v) ?? '');
    if ($v === '') return null;
    return mb_substr($v, 0, $max);
}

// Описание: оставляем только простую разметку — абзацы, жирный, курсив, списки, ссылки
function clean_html($v): ?string
{
    $v = clean_text($v, 20000);
    if ($v === null) return null;
    $v = strip_tags($v, '<p><br><b><strong><i><em><ul><ol><li><a>');
    $v = preg_replace_callback('~<a\b[^>]*>~i', function ($m) {
        return preg_match('~href\s*=\s*"(https?://[^"<>]+|[a-z0-9_./#?=&-]+)"~i', $m[0], $h)
            ? '<a href="' . htmlspecialchars($h[1], ENT_QUOTES) . '">' : '<a>';
    }, $v) ?? '';
    $v = preg_replace('~<(p|br|b|strong|i|em|ul|ol|li)\b[^>]*>~i', '<$1>', $v) ?? '';
    return $v;
}

function opt_values($opts, array $cat): array
{
    if ($opts === 'cats') return array_column($cat['cats'], 'id');
    if ($opts === 'lines') return array_column($cat['lines'], 'id');
    return array_map(fn($o) => is_array($o) ? (string)$o[0] : (string)$o, (array)$opts);
}

function clean_field(array $f, $v, array $cat, array $item)
{
    $t = $f['type'];
    switch ($t) {
        case 'text': return clean_text($v, (int)($f['max'] ?? 300));
        case 'textarea': return clean_text($v, (int)($f['max'] ?? 5000));
        case 'html': return clean_html($v);
        case 'number':
        case 'money':
            if ($v === null || $v === '') return null;
            $n = (int)round((float)str_replace([' ', ' ', ','], ['', '', '.'], (string)$v));
            return $n < 0 ? 0 : $n;
        case 'bool': return (bool)$v;
        case 'select':
            if ($v === null || $v === '') return null;
            return in_array((string)$v, opt_values($f['options'] ?? [], $cat), true) ? (string)$v : null;
        case 'sizes':
            $ok = opt_values($f['options'] ?? [], $cat);
            $v = array_values(array_filter((array)$v, fn($s) => in_array((string)$s, $ok, true)));
            // в порядке из конфига, а не как отметили
            $v = array_values(array_filter($ok, fn($s) => in_array($s, $v, true)));
            return $v ?: null;
        case 'stock':
            // наличие: размер → true/false (режим «есть / нет») или число штук
            $mode = cfg('stock_mode', 'bool');
            $keys = isset($f['options']) ? opt_values($f['options'], $cat) : (array)($item[$f['sizesFrom'] ?? 'sizes'] ?? []);
            $out = [];
            foreach ($keys as $k) {
                $x = is_array($v) ? ($v[$k] ?? null) : null;
                $out[$k] = $mode === 'count' ? max(0, (int)$x) : ($x === null ? true : (bool)$x);
            }
            return $out ?: null;
        case 'color':
            if ($v === null || $v === '') return null;
            $v = strtolower(trim((string)$v));
            // specials — особые значения вместо цвета: ['stripe'] или [['stripe', 'Полоска']] (как читает admin.js)
            $sp = array_map(fn($s) => strtolower((string)(is_array($s) ? ($s[0] ?? '') : $s)), (array)($f['specials'] ?? []));
            if (in_array($v, $sp, true)) return $v;
            return preg_match('~^#[0-9a-f]{6}$~', $v) ? $v : null;
        case 'list':
            $v = array_values(array_filter(array_map(fn($x) => clean_text($x, 500), (array)$v)));
            return $v ?: [];
        case 'pairs':
            $out = [];
            foreach ((array)$v as $p) {
                $a = clean_text($p[0] ?? null, 80);
                $b = clean_text($p[1] ?? null, 300);
                if ($a && $b) $out[] = [$a, $b];
            }
            return $out;
        case 'declaration':
            $num = clean_text($v['num'] ?? null, 120);
            $url = clean_text($v['url'] ?? null, 500);
            if ($url && !preg_match('~^https?://~i', $url)) $url = null;
            return ($num || $url) ? ['num' => $num, 'url' => $url] : null;
        case 'photos':
            return array_values(array_filter(array_map(fn($x) => clean_asset($x), (array)$v)));
        case 'image':
            return clean_asset($v);
        case 'variants':
            $out = [];
            foreach (array_slice((array)$v, 0, 40) as $i => $vin) {
                if (!is_array($vin)) continue;
                $old = $item['variants'][$i] ?? [];
                $out[] = clean_item($f['fields'], $vin, $cat, $item, $old);
            }
            return $out;
    }
    return null;
}

// путь к картинке сайта: только внутри разрешённых папок, без выхода наверх
function clean_asset($v): ?string
{
    if (!is_string($v) || $v === '' || str_contains($v, '..')) return null;
    if (!preg_match('~^img/[a-z0-9_./-]+$~i', $v)) return null;
    return $v;
}

function clean_item(array $fields, array $in, array $cat, array $item, array $old = []): array
{
    $out = $old; // поля, которых нет в форме (например, ссылки на ВК), сохраняем как были
    foreach ($fields as $f) {
        if (!array_key_exists($f['key'], $in)) continue;
        $out[$f['key']] = clean_field($f, $in[$f['key']], $cat, $item + $in);
    }
    // фото при наведении — номер, не выходящий за число фото
    foreach ($fields as $f) {
        if ($f['type'] === 'photos' && !empty($f['hoverKey'])) {
            $n = count($out[$f['key']] ?? []);
            $h = (int)($in[$f['hoverKey']] ?? $out[$f['hoverKey']] ?? 1);
            $out[$f['hoverKey']] = $n > 1 ? min(max($h, 0), $n - 1) : 0;
        }
    }
    return $out;
}

function product_fields(): array
{
    return cfg('product', [])['fields'] ?? [];
}

function product_title_key(): string
{
    return cfg('product', [])['title'] ?? 'name';
}

function catalog_save_product(array $in, array $user): array
{
    $result = null;
    store_update('catalog.json', function ($c) use ($in, $user, &$result) {
        $c += ['cats' => [], 'lines' => [], 'products' => []];
        store_backup('catalog.json');
        $id = (string)($in['id'] ?? '');
        $idx = null;
        foreach ($c['products'] as $i => $p) if ($p['id'] === $id) $idx = $i;
        $old = $idx === null ? [] : $c['products'][$idx];
        $p = clean_item(product_fields(), $in, $c, $old, $old);
        foreach (product_fields() as $f) {
            if (!empty($f['required']) && ($p[$f['key']] ?? null) === null) fail('Заполните поле «' . $f['label'] . '»');
        }
        if ($idx === null) {
            // новый товар: id из названия, уникальный; встаёт первым в списке
            $base = slugify((string)($p[product_title_key()] ?? 'item'));
            $ids = array_column($c['products'], 'id');
            $nid = $base;
            for ($k = 2; in_array($nid, $ids, true); $k++) $nid = $base . '-' . $k;
            $p['id'] = $nid;
            $p['created'] = now_iso();
            array_unshift($c['products'], $p);
        } else {
            $p['id'] = $old['id'];
            $c['products'][$idx] = $p;
        }
        $p['updated'] = now_iso();
        $p['updatedBy'] = $user['login'];
        foreach ($c['products'] as $i => $x) if ($x['id'] === $p['id']) $c['products'][$i] = $p;
        $c['updated'] = now_iso();
        $result = $p;
        return $c;
    }, []);
    catalog_publish();
    return $result;
}

function catalog_delete_product(string $id): void
{
    store_update('catalog.json', function ($c) use ($id) {
        store_backup('catalog.json');
        $c['products'] = array_values(array_filter($c['products'] ?? [], fn($p) => $p['id'] !== $id));
        $c['updated'] = now_iso();
        return $c;
    }, []);
    catalog_publish();
}

// порядок товаров на сайте = порядок в списке
function catalog_reorder(array $ids): void
{
    store_update('catalog.json', function ($c) use ($ids) {
        $by = [];
        foreach ($c['products'] as $p) $by[$p['id']] = $p;
        $out = [];
        foreach ($ids as $id) if (isset($by[$id])) { $out[] = $by[$id]; unset($by[$id]); }
        $c['products'] = array_merge($out, array_values($by));
        $c['updated'] = now_iso();
        return $c;
    }, []);
    catalog_publish();
}

// массовые действия: скрыть, показать, новинка, скидка в процентах (ставит старую цену и новую)
function catalog_bulk(array $ids, string $action, $value): int
{
    $n = 0;
    store_update('catalog.json', function ($c) use ($ids, $action, $value, &$n) {
        store_backup('catalog.json');
        $priceKey = cfg('product', [])['priceKey'] ?? 'price';
        $oldKey = cfg('product', [])['oldPriceKey'] ?? 'old';
        foreach ($c['products'] as &$p) {
            if (!in_array($p['id'], $ids, true)) continue;
            $n++;
            if ($action === 'hide') $p['hidden'] = true;
            elseif ($action === 'show') $p['hidden'] = false;
            elseif ($action === 'new') $p[cfg('product', [])['newKey'] ?? 'isNew'] = (bool)$value;
            elseif ($action === 'discount') {
                $pct = max(1, min(90, (int)$value));
                $base = (int)($p[$oldKey] ?: $p[$priceKey]);
                $p[$oldKey] = $base;
                $p[$priceKey] = (int)(round($base * (100 - $pct) / 100 / 10) * 10);
            } elseif ($action === 'undiscount') {
                if (!empty($p[$oldKey])) { $p[$priceKey] = (int)$p[$oldKey]; $p[$oldKey] = null; }
            } elseif ($action === 'cat' || $action === 'line') {
                $coll = $action === 'cat' ? 'cats' : 'lines';
                $v = (string)$value;
                if ($v === '' && $action === 'cat') throw new InvalidArgumentException('Выберите раздел');
                if ($v !== '' && !in_array($v, array_column($c[$coll] ?? [], 'id'), true)) throw new InvalidArgumentException('Нет такого раздела');
                $p[cfg('product', [])[$action === 'cat' ? 'catKey' : 'lineKey'] ?? $action] = $v === '' ? null : $v;
            }
        }
        unset($p);
        $c['updated'] = now_iso();
        return $c;
    }, []);
    catalog_publish();
    return $n;
}

// разделы и линейки: список целиком (порядок, названия, скрытие, картинка плитки)
function catalog_save_collection(string $name, array $items): array
{
    if (!in_array($name, ['cats', 'lines'], true)) fail('Нет такого списка');
    $fields = cfg('collections', [])[$name] ?? [['key' => 'name', 'type' => 'text', 'label' => 'Название', 'required' => true]];
    $saved = [];
    store_update('catalog.json', function ($c) use ($name, $items, $fields, &$saved) {
        store_backup('catalog.json');
        $old = [];
        foreach ($c[$name] ?? [] as $x) $old[$x['id']] = $x;
        $out = [];
        $ids = [];
        foreach ($items as $in) {
            if (!is_array($in)) continue;
            $id = (string)($in['id'] ?? '');
            $prev = $old[$id] ?? [];
            $x = clean_item($fields, $in, $c, $prev, $prev);
            if (empty($x['name'])) continue;
            if ($id === '' || !isset($old[$id])) {
                $id = slugify($x['name']);
                for ($k = 2; in_array($id, $ids, true) || isset($old[$id]) && !in_array($id, array_column($items, 'id'), true); $k++) $id = slugify($x['name']) . '-' . $k;
            }
            $x['id'] = $id;
            $x['hidden'] = !empty($in['hidden']);
            $ids[] = $id;
            $out[] = $x;
        }
        // раздел, в котором есть товары, удалить нельзя — только скрыть
        $key = $name === 'cats' ? (cfg('product', [])['catKey'] ?? 'cat') : (cfg('product', [])['lineKey'] ?? 'line');
        foreach ($old as $id => $x) {
            if (in_array($id, $ids, true)) continue;
            foreach ($c['products'] as $p) if (($p[$key] ?? null) === $id) fail('В «' . $x['name'] . '» есть товары — его можно скрыть, но не удалить');
        }
        $c[$name] = $out;
        $c['updated'] = now_iso();
        $saved = $out;
        return $c;
    }, []);
    catalog_publish();
    return $saved;
}
