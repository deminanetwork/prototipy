<?php
/* Кабинет магазина — общая загрузка: конфиг сайта, папка данных, мелкие помощники.
   Движок один для любых магазинов; всё, что отличается у сайтов, — в их shop-config.php и адаптере. */
declare(strict_types=1);

const SHOP_ENGINE = '0.1';

// Корень сайта: на хостинге движок лежит в <сайт>/admin/, локально путь задаёт dev/serve.sh
define('SITE_ROOT', rtrim((string)(getenv('SHOP_SITE_ROOT') ?: dirname(__DIR__, 2)), '/'));
$__cfgFile = (string)(getenv('SHOP_CONFIG') ?: SITE_ROOT . '/shop-config.php');
if (!is_file($__cfgFile)) {
    http_response_code(500);
    exit('Нет файла настроек магазина: ' . basename($__cfgFile));
}
$CFG = require $__cfgFile;
define('CFG_DIR', dirname($__cfgFile));
date_default_timezone_set((string)($CFG['timezone'] ?? 'Europe/Moscow'));
define('DATA_DIR', rtrim(path_from_cfg($CFG['data_dir'] ?? 'shop-data'), '/'));
if (!empty($CFG['adapter'])) require_once path_from_cfg($CFG['adapter']);

require_once __DIR__ . '/store.php';

function path_from_cfg(string $p): string
{
    // абсолютный путь: /… на маке и хостинге, C:\… на Windows
    return preg_match('~^([/\\\\]|[A-Za-z]:[/\\\\])~', $p) ? $p : CFG_DIR . '/' . $p;
}

function cfg(string $key, $default = null)
{
    global $CFG;
    return $CFG[$key] ?? $default;
}

function has_module(string $m): bool
{
    return in_array($m, cfg('modules', []), true);
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $msg, int $code = 400): void
{
    json_out(['ok' => false, 'error' => $msg], $code);
}

function body(): array
{
    static $b = null;
    if ($b === null) {
        $raw = file_get_contents('php://input') ?: '';
        $b = $raw === '' ? [] : (json_decode($raw, true) ?? []);
        if (!is_array($b)) $b = [];
    }
    return $b;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function client_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    // показ с компьютера через туннель Cloudflare: все запросы приходят с 127.0.0.1, настоящий адрес — в заголовке
    // Cloudflare. Верим ему только при переменной окружения SHOP_TRUST_TUNNEL=1 — на хостинге её не ставить, заголовок подделывается
    if (getenv('SHOP_TRUST_TUNNEL') === '1' && in_array($ip, ['127.0.0.1', '::1'], true) && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])
        && filter_var($_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)) return $_SERVER['HTTP_CF_CONNECTING_IP'];
    return $ip;
}

function now_iso(): string
{
    return date('c');
}

// Русские названия → латиница для id товара и имён файлов
function slugify(string $s): string
{
    $map = ['а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y','к'=>'k',
        'л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'ts',
        'ч'=>'ch','ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya'];
    $s = mb_strtolower(trim($s));
    $s = strtr($s, $map);
    $s = preg_replace('~[^a-z0-9]+~', '-', $s) ?? '';
    return trim($s, '-') ?: 'item';
}
