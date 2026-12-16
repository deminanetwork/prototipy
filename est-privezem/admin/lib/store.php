<?php
/* Хранение: JSON-файлы в папке данных. Запись атомарная (временный файл + переименование),
   чтение-изменение-запись — под эксклюзивной блокировкой, чтобы два заказа одновременно не затёрли друг друга. */
declare(strict_types=1);

function store_path(string $rel): string
{
    if (str_contains($rel, '..')) throw new RuntimeException('bad path');
    return DATA_DIR . '/' . ltrim($rel, '/');
}

function store_read(string $rel, $default = null)
{
    $f = store_path($rel);
    if (!is_file($f)) return $default;
    $fp = fopen($f, 'r');
    if (!$fp) return $default;
    flock($fp, LOCK_SH);
    $s = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    $d = json_decode((string)$s, true);
    return $d ?? $default;
}

function store_write(string $rel, $data): void
{
    $f = store_path($rel);
    $dir = dirname($f);
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    $tmp = $f . '.tmp' . bin2hex(random_bytes(4));
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false || file_put_contents($tmp, $json, LOCK_EX) === false) {
        @unlink($tmp);
        throw new RuntimeException('не удалось записать ' . $rel);
    }
    rename($tmp, $f);
}

// Чтение → изменение → запись под одной блокировкой. $fn получает данные и возвращает новые.
function store_update(string $rel, callable $fn, $default = [])
{
    $f = store_path($rel);
    $dir = dirname($f);
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    $lock = fopen($f . '.lock', 'c');
    flock($lock, LOCK_EX);
    try {
        $cur = store_read($rel, $default);
        $new = $fn($cur);
        store_write($rel, $new);
        return $new;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

// Копия перед изменением каталога — на случай «верните как было». Хранится 60 последних.
function store_backup(string $rel): void
{
    $f = store_path($rel);
    if (!is_file($f)) return;
    $dir = DATA_DIR . '/backup';
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    $name = pathinfo($rel, PATHINFO_FILENAME);
    copy($f, $dir . '/' . $name . '-' . date('Ymd-His') . '.json');
    $all = glob($dir . '/' . $name . '-*.json') ?: [];
    sort($all);
    foreach (array_slice($all, 0, max(0, count($all) - 60)) as $old) @unlink($old);
}
