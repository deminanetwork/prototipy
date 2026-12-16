<?php
/* Вход в кабинет: пользователи в users.json (пароли — только хэши), роли owner (владелец) и manager (менеджер).
   Сессия PHP с защищённой cookie, CSRF-токен на все изменения, после 5 неверных паролей подряд — пауза 15 минут. */
declare(strict_types=1);

const ROLES = ['owner' => 'Владелец', 'manager' => 'Менеджер'];
// что видит менеджер; владелец видит всё.
// «есть привезём»: менеджер — только товары и разделы (без заказов, настроек и доступов)
const MANAGER_MODULES = ['products', 'cats'];

function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('shopadm');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https(),
    ]);
    session_start();
    // сессия живёт 12 часов без действий
    if (isset($_SESSION['t']) && time() - $_SESSION['t'] > 12 * 3600) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['t'] = time();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function users(): array
{
    return store_read('users.json', []);
}

function find_user(string $login): ?array
{
    foreach (users() as $u) if (strcasecmp($u['login'], $login) === 0) return $u;
    return null;
}

function current_user(): ?array
{
    session_boot();
    if (empty($_SESSION['u'])) return null;
    $u = find_user($_SESSION['u']);
    if (!$u || !empty($u['disabled'])) return null;
    return $u;
}

function public_user(array $u): array
{
    return ['login' => $u['login'], 'name' => $u['name'] ?? $u['login'], 'role' => $u['role'],
            'roleName' => ROLES[$u['role']] ?? $u['role']];
}

function can(string $module, ?array $u = null): bool
{
    $u = $u ?? current_user();
    if (!$u) return false;
    if (!has_module($module) && $module !== 'users') return false;
    if ($u['role'] === 'owner') return true;
    return in_array($module, MANAGER_MODULES, true);
}

function require_user(?string $module = null): array
{
    $u = current_user();
    if (!$u) fail('Нужно войти', 401);
    if ($module && !can($module, $u)) fail('Нет доступа к этому разделу', 403);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        $t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!hash_equals($_SESSION['csrf'] ?? '', $t)) fail('Сессия устарела — обновите страницу', 419);
    }
    return $u;
}

function login_blocked(string $ip): int
{
    $f = store_read('auth/fails.json', []);
    $r = $f[$ip] ?? null;
    return ($r && ($r['until'] ?? 0) > time()) ? (int)$r['until'] - time() : 0;
}

function login_attempt(string $login, string $pass): ?array
{
    $ip = client_ip();
    if ($wait = login_blocked($ip)) fail('Слишком много попыток. Попробуйте через ' . ceil($wait / 60) . ' мин.', 429);
    $u = find_user($login);
    $ok = $u && empty($u['disabled']) && password_verify($pass, $u['hash']);
    store_update('auth/fails.json', function ($f) use ($ip, $ok) {
        $now = time();
        foreach ($f as $k => $r) if (($r['until'] ?? 0) < $now && ($r['last'] ?? 0) < $now - 3600) unset($f[$k]);
        if ($ok) { unset($f[$ip]); return $f; }
        $r = $f[$ip] ?? ['n' => 0, 'until' => 0];
        $r['n']++;
        $r['last'] = $now;
        if ($r['n'] >= 5) { $r['until'] = $now + 900; $r['n'] = 0; }
        $f[$ip] = $r;
        return $f;
    }, []);
    if (!$ok) return null;
    session_boot();
    session_regenerate_id(true);
    $_SESSION['u'] = $u['login'];
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $u;
}

function logout(): void
{
    session_boot();
    $_SESSION = [];
    session_regenerate_id(true);
}

function save_user(array $in, array $by): array
{
    $login = strtolower(trim((string)($in['login'] ?? '')));
    if (!preg_match('~^[a-z0-9._-]{3,32}$~', $login)) fail('Логин: 3–32 латинские буквы, цифры, точка, дефис');
    $role = ($in['role'] ?? 'manager') === 'owner' ? 'owner' : 'manager';
    $name = trim((string)($in['name'] ?? '')) ?: $login;
    $pass = (string)($in['password'] ?? '');
    $isNew = !find_user($login);
    if ($isNew && strlen($pass) < 8) fail('Пароль — не короче 8 символов');
    if ($pass !== '' && strlen($pass) < 8) fail('Пароль — не короче 8 символов');
    store_update('users.json', function ($list) use ($login, $role, $name, $pass, $by) {
        $found = false;
        foreach ($list as &$u) {
            if (strcasecmp($u['login'], $login) !== 0) continue;
            $found = true;
            // последнего владельца в менеджеры не переводим — иначе в кабинет никто не попадёт в настройки
            $owners = array_filter($list, fn($x) => $x['role'] === 'owner');
            if ($u['role'] === 'owner' && $role !== 'owner' && count($owners) <= 1) fail('Должен остаться хотя бы один владелец');
            $u['role'] = $role;
            $u['name'] = $name;
            if ($pass !== '') $u['hash'] = password_hash($pass, PASSWORD_DEFAULT);
        }
        unset($u);
        if (!$found) $list[] = ['login' => $login, 'name' => $name, 'role' => $role,
            'hash' => password_hash($pass, PASSWORD_DEFAULT), 'created' => now_iso(), 'by' => $by['login']];
        return $list;
    }, []);
    return public_user(find_user($login));
}

function delete_user(string $login, array $by): void
{
    if (strcasecmp($login, $by['login']) === 0) fail('Себя удалить нельзя');
    store_update('users.json', function ($list) use ($login) {
        $u = null;
        foreach ($list as $x) if (strcasecmp($x['login'], $login) === 0) $u = $x;
        if ($u && $u['role'] === 'owner' && count(array_filter($list, fn($x) => $x['role'] === 'owner')) <= 1) fail('Должен остаться хотя бы один владелец');
        return array_values(array_filter($list, fn($x) => strcasecmp($x['login'], $login) !== 0));
    }, []);
}
