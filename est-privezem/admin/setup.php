<?php
/* Первый вход: php admin/setup.php <логин> "<Имя>" — создаёт владельца и спрашивает пароль в консоли.
   Пароль нигде не сохраняется в открытом виде. Из браузера этот файл не запускается. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/lib/boot.php';
require __DIR__ . '/lib/auth.php';
$login = strtolower($argv[1] ?? '');
$name = $argv[2] ?? $login;
if ($login === '') { fwrite(STDERR, "Использование: php admin/setup.php <логин> \"Имя\" [owner|manager]\n"); exit(1); }
$role = ($argv[3] ?? 'owner') === 'manager' ? 'manager' : 'owner';
$pass = getenv('SHOP_PASS') ?: '';
if ($pass === '') {
    fwrite(STDOUT, 'Пароль (от 8 символов): ');
    system('stty -echo'); $pass = trim((string)fgets(STDIN)); system('stty echo'); fwrite(STDOUT, "\n");
}
$u = save_user(['login' => $login, 'name' => $name, 'role' => $role, 'password' => $pass], ['login' => 'setup']);
fwrite(STDOUT, "Готово: {$u['login']} ({$u['roleName']})\n");
