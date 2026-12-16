<?php
/* API кабинета: /admin/api.php?a=<действие>. Все ответы — JSON. Изменения — только POST с CSRF-токеном. */
declare(strict_types=1);
require __DIR__ . '/lib/boot.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/catalog.php';
require __DIR__ . '/lib/images.php';
require __DIR__ . '/lib/notify.php';
require __DIR__ . '/lib/orders.php';
require __DIR__ . '/lib/promos.php';

header('X-Content-Type-Options: nosniff');
$a = (string)($_GET['a'] ?? '');
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$b = body();

// какие разделы видит пользователь и как устроены формы — кабинет рисует себя по этому описанию
function ui_config(array $u): array
{
    $mods = array_values(array_filter(array_merge(cfg('modules', []), ['users']), fn($m) => can($m, $u)));
    return ['name' => cfg('name', 'Магазин'), 'siteUrl' => cfg('site_url', ''), 'modules' => $mods,
        'product' => cfg('product', []), 'collections' => cfg('collections', []), 'stockMode' => cfg('stock_mode', 'bool'),
        'statuses' => statuses(), 'orderFields' => cfg('order_fields', []), 'images' => array_map(fn($k) => ['thumb' => $k['thumb'] ?? '{base}', 'full' => $k['full'] ?? ($k['thumb'] ?? '{base}')], image_kinds()),
        'settings' => cfg('settings', []), 'promoRules' => cfg('promo_rules', []), 'labels' => cfg('labels', []),
        // правки для «есть привезём»: ссылка на нашу страницу заказов, подпись отметки вместо «Новинка», без скидок и без Telegram
        'ordersLink' => ($u['role'] ?? '') === 'owner' ? cfg('orders_link', '') : '',   /* ссылку на заказы видит только владелец */
        'newLabel' => cfg('new_label', 'Новинка'),
        'hasOld' => (bool)array_filter(cfg('product', [])['fields'] ?? [], fn($f) => ($f['key'] ?? '') === (cfg('product', [])['oldPriceKey'] ?? 'old')),
        'notifyCard' => (bool)cfg('settings_notify', true), 'roleHint' => cfg('role_hint', '')];
}

try {
    switch ($a) {
        case 'me':
            $u = current_user();
            json_out(['ok' => true, 'user' => $u ? public_user($u) : null, 'csrf' => $_SESSION['csrf'] ?? null, 'needsSetup' => !users(),
                      'config' => $u ? ui_config($u) : ['name' => cfg('name', 'Магазин')]]);
        case 'setup':
            // первый владелец: на маке — без кода, на хостинге — по одноразовому коду из файла setup-code.txt в папке данных
            if (!$post) fail('POST');
            if (users()) fail('Владелец уже создан — войдите', 403);
            $local = in_array(client_ip(), ['127.0.0.1', '::1'], true);
            $code = trim((string)@file_get_contents(DATA_DIR . '/setup-code.txt'));
            if (!$local && ($code === '' || !hash_equals($code, trim((string)($b['code'] ?? ''))))) fail('Неверный код первого входа', 403);
            save_user(['login' => $b['login'] ?? '', 'name' => $b['name'] ?? '', 'role' => 'owner', 'password' => $b['password'] ?? ''], ['login' => 'setup']);
            @unlink(DATA_DIR . '/setup-code.txt');
            $u = login_attempt((string)$b['login'], (string)$b['password']);
            json_out(['ok' => true, 'user' => public_user($u), 'csrf' => $_SESSION['csrf'], 'config' => ui_config($u)]);
        case 'login':
            if (!$post) fail('POST');
            $u = login_attempt((string)($b['login'] ?? ''), (string)($b['password'] ?? ''));
            if (!$u) fail('Неверный логин или пароль', 401);
            json_out(['ok' => true, 'user' => public_user($u), 'csrf' => $_SESSION['csrf'], 'config' => ui_config($u)]);
        case 'logout':
            logout();
            json_out(['ok' => true]);

        /* ---------- заказы ---------- */
        case 'orders.list':
            require_user('orders');
            json_out(['ok' => true, 'orders' => list_orders((string)($_GET['status'] ?? ''), (string)($_GET['q'] ?? ''))]);
        case 'orders.get':
            require_user('orders');
            json_out(['ok' => true, 'order' => get_order((string)($_GET['num'] ?? ''))]);
        case 'orders.update':
            $u = require_user('orders');
            json_out(['ok' => true, 'order' => update_order((string)($b['num'] ?? ''), $b, $u)]);
        case 'orders.csv':
            require_user('orders');
            orders_csv();

        /* ---------- каталог ---------- */
        case 'catalog':
            require_user('products');
            json_out(['ok' => true, 'catalog' => catalog_get()]);
        case 'product.save':
            $u = require_user('products');
            json_out(['ok' => true, 'product' => catalog_save_product((array)($b['product'] ?? []), $u)]);
        case 'product.delete':
            require_user('products');
            catalog_delete_product((string)($b['id'] ?? ''));
            json_out(['ok' => true]);
        case 'products.reorder':
            require_user('products');
            catalog_reorder(array_map('strval', (array)($b['ids'] ?? [])));
            json_out(['ok' => true]);
        case 'products.bulk':
            require_user('products');
            json_out(['ok' => true, 'n' => catalog_bulk(array_map('strval', (array)($b['ids'] ?? [])), (string)($b['action'] ?? ''), $b['value'] ?? null)]);
        case 'collection.save':
            require_user('cats');
            json_out(['ok' => true, 'items' => catalog_save_collection((string)($b['name'] ?? ''), (array)($b['items'] ?? []))]);
        case 'upload':
            require_user('products');
            json_out(['ok' => true] + upload_image((string)($_POST['kind'] ?? 'photo'), $_FILES['file'] ?? [], (string)($_POST['hint'] ?? '')));

        /* ---------- акции ---------- */
        case 'promos.get':
            require_user('promos');
            json_out(['ok' => true, 'promos' => promos_get()]);
        case 'promos.save':
            require_user('promos');
            json_out(['ok' => true, 'promos' => promos_save($b)]);

        /* ---------- настройки ---------- */
        case 'settings.get':
            require_user('settings');
            $s = store_read('settings.json', []);
            if (!empty($s['notify']['tg_token'])) $s['notify']['tg_token'] = '••••' . substr($s['notify']['tg_token'], -4);
            json_out(['ok' => true, 'settings' => $s]);
        case 'settings.save':
            require_user('settings');
            $s = store_update('settings.json', function ($s) use ($b) {
                foreach (cfg('settings', []) as $group) foreach ($group['fields'] as $f) {
                    $s['site'][$f['key']] = clean_field($f, $b['site'][$f['key']] ?? null, ['cats' => [], 'lines' => []], []);
                }
                $n = (array)($b['notify'] ?? []);
                $tok = trim((string)($n['tg_token'] ?? ''));
                if ($tok !== '' && !str_starts_with($tok, '••••')) {
                    if (!preg_match('~^\d+:[A-Za-z0-9_-]{30,}$~', $tok)) fail('Токен бота выглядит неправильно');
                    $s['notify']['tg_token'] = $tok;
                } elseif ($tok === '') unset($s['notify']['tg_token']);
                $chats = notify_chats((string)($n['tg_chat'] ?? ''));
                foreach ($chats as $c) if (!preg_match('~^(-?\d{5,20}|@[A-Za-z0-9_]{5,32})$~', $c)) fail('ID чата «' . $c . '»: нужны числа через запятую');
                $s['notify']['tg_chat'] = $chats ? implode(', ', array_slice($chats, 0, 10)) : null;
                $mail = clean_text($n['email'] ?? null, 200);
                if ($mail && !filter_var($mail, FILTER_VALIDATE_EMAIL)) fail('Проверьте почту для заказов');
                $s['notify']['email'] = $mail;
                $s['updated'] = now_iso();
                return $s;
            }, []);
            catalog_publish();
            json_out(['ok' => true]);
        case 'settings.test':
            require_user('settings');
            $s = store_read('settings.json', []);
            if (empty($s['notify']['tg_token']) || empty($s['notify']['tg_chat'])) fail('Сначала сохраните токен бота и чат');
            $bad = [];
            foreach (notify_chats((string)$s['notify']['tg_chat']) as $c) {
                if (!notify_telegram($s['notify']['tg_token'], $c, 'Проверка: уведомления о заказах с сайта ' . cfg('name', '') . ' будут приходить сюда.')) $bad[] = $c;
            }
            if ($bad) fail('Не дошло до ' . implode(', ', $bad) . ': этот человек должен открыть бота и нажать «Запустить», а ID — быть числом из @userinfobot');
            json_out(['ok' => true]);

        /* ---------- доступы ---------- */
        case 'users.list':
            require_user('users');
            json_out(['ok' => true, 'users' => array_map('public_user', users())]);
        case 'users.save':
            $u = require_user('users');
            json_out(['ok' => true, 'user' => save_user($b, $u)]);
        case 'users.delete':
            $u = require_user('users');
            delete_user((string)($b['login'] ?? ''), $u);
            json_out(['ok' => true]);
        case 'me.password':
            $u = require_user();
            if (!password_verify((string)($b['old'] ?? ''), $u['hash'])) fail('Текущий пароль не подходит');
            save_user(['login' => $u['login'], 'role' => $u['role'], 'name' => $u['name'] ?? $u['login'], 'password' => (string)($b['new'] ?? '')], $u);
            json_out(['ok' => true]);
    }
    fail('Нет такого действия', 404);
} catch (InvalidArgumentException $e) {
    fail($e->getMessage());
} catch (Throwable $e) {
    error_log('shop-admin: ' . $e->getMessage() . ' ' . $e->getFile() . ':' . $e->getLine());
    fail('Ошибка на сервере. Попробуйте ещё раз — если повторится, напишите нам.', 500);
}
