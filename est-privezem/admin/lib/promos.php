<?php
/* Акции (модуль promos): промокоды и правила акций магазина в promos.json.
   Что делает каждое правило на сайте — решает адаптер сайта (site_totals), здесь — хранение и проверка кода. */
declare(strict_types=1);

function promos_get(): array
{
    $p = store_read('promos.json', []);
    $p['codes'] = $p['codes'] ?? [];
    $p['rules'] = $p['rules'] ?? (cfg('promo_rules_default') ?? []);
    return $p;
}

function promo_find(?string $code, int $sub): ?array
{
    if (!$code) return null;
    $code = mb_strtoupper(trim($code));
    foreach (promos_get()['codes'] as $c) {
        if (mb_strtoupper($c['code']) !== $code || empty($c['active'])) continue;
        $today = date('Y-m-d');
        if (!empty($c['from']) && $today < $c['from']) return null;
        if (!empty($c['to']) && $today > $c['to']) return null;
        if (!empty($c['min']) && $sub < (int)$c['min']) return null;
        if (!empty($c['limit']) && (int)($c['used'] ?? 0) >= (int)$c['limit']) return null;
        return $c;
    }
    return null;
}

function promo_discount(array $c, int $base): int
{
    return $c['type'] === 'rub' ? min($base, (int)$c['value']) : (int)round($base * min(90, (int)$c['value']) / 100);
}

function promo_used(string $code): void
{
    store_update('promos.json', function ($p) use ($code) {
        foreach ($p['codes'] ?? [] as $i => $c) if (mb_strtoupper($c['code']) === mb_strtoupper($code)) $p['codes'][$i]['used'] = (int)($c['used'] ?? 0) + 1;
        return $p;
    }, []);
}

function promos_save(array $in): array
{
    $codes = [];
    $seen = [];
    foreach ((array)($in['codes'] ?? []) as $c) {
        $code = mb_strtoupper(trim((string)($c['code'] ?? '')));
        if ($code === '') continue;
        if (!preg_match('~^[A-ZА-ЯЁ0-9_-]{2,30}$~u', $code)) fail('Промокод «' . $code . '»: только буквы, цифры, дефис');
        if (isset($seen[$code])) fail('Промокод «' . $code . '» повторяется');
        $seen[$code] = true;
        $type = ($c['type'] ?? 'pct') === 'rub' ? 'rub' : 'pct';
        $val = max(1, (int)($c['value'] ?? 0));
        if ($type === 'pct' && $val > 90) fail('Скидка по промокоду — не больше 90%');
        $d = fn($x) => preg_match('~^\d{4}-\d{2}-\d{2}$~', (string)$x) ? (string)$x : null;
        $codes[] = ['code' => $code, 'type' => $type, 'value' => $val, 'from' => $d($c['from'] ?? null), 'to' => $d($c['to'] ?? null),
            'min' => max(0, (int)($c['min'] ?? 0)) ?: null, 'limit' => max(0, (int)($c['limit'] ?? 0)) ?: null,
            'used' => (int)($c['used'] ?? 0), 'active' => !empty($c['active']), 'note' => clean_text($c['note'] ?? null, 200)];
    }
    $rules = [];
    foreach ((array)(cfg('promo_rules') ?? []) as $r) {
        $x = $in['rules'][$r['key']] ?? [];
        $rules[$r['key']] = ['on' => !empty($x['on'])];
        foreach ($r['params'] ?? [] as $pk => $pdef) $rules[$r['key']][$pk] = max((int)$pdef['min'], min((int)$pdef['max'], (int)($x[$pk] ?? $pdef['default'])));
    }
    $p = store_update('promos.json', function ($p) use ($codes, $rules) {
        // счётчик использований берём из файла, а не из формы — заказы могли прийти, пока форма была открыта
        $used = [];
        foreach ($p['codes'] ?? [] as $c) $used[$c['code']] = (int)($c['used'] ?? 0);
        foreach ($codes as &$c) $c['used'] = $used[$c['code']] ?? 0;
        unset($c);
        return ['codes' => $codes, 'rules' => $rules, 'updated' => now_iso()];
    }, []);
    catalog_publish();
    return $p;
}
