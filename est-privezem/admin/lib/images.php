<?php
/* Загрузка фото из кабинета: проверяем, что это картинка, пересохраняем через GD (заодно уходят метаданные
   и всё лишнее внутри файла) и режем в размеры, которые описаны в конфиге сайта (images.<вид>.outputs). */
declare(strict_types=1);

function image_kinds(): array
{
    return cfg('images', []);
}

function load_image(string $file)
{
    $info = @getimagesize($file);
    if (!$info) fail('Это не картинка');
    [$w, $h, $type] = $info;
    if ($w * $h > 60_000_000) fail('Слишком большое фото — уменьшите до 8000 пикселей по большей стороне');
    switch ($type) {
        case IMAGETYPE_JPEG: $im = @imagecreatefromjpeg($file); break;
        case IMAGETYPE_PNG: $im = @imagecreatefrompng($file); break;
        case IMAGETYPE_WEBP: $im = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file) : false; break;
        default: fail('Нужен JPG, PNG или WebP');
    }
    if (!$im) fail('Не получилось открыть фото');
    // поворот по EXIF: фото с телефона иначе лягут на бок
    if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int)(@exif_read_data($file)['Orientation'] ?? 1);
        if ($o === 3) $im = imagerotate($im, 180, 0);
        elseif ($o === 6) $im = imagerotate($im, -90, 0);
        elseif ($o === 8) $im = imagerotate($im, 90, 0);
    }
    // прозрачный PNG — на белый фон
    $bg = imagecreatetruecolor(imagesx($im), imagesy($im));
    imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
    imagecopy($bg, $im, 0, 0, 0, 0, imagesx($im), imagesy($im));
    return $bg;
}

function render_output($src, array $o)
{
    $w = imagesx($src);
    $h = imagesy($src);
    $sx = 0; $sy = 0; $sw = $w; $sh = $h;
    if (!empty($o['crop'])) { // обрезка по центру до пропорции, например [4, 5]
        [$a, $b] = $o['crop'];
        $r = $a / $b;
        if ($w / $h > $r) { $sw = (int)round($h * $r); $sx = (int)(($w - $sw) / 2); }
        else { $sh = (int)round($w / $r); $sy = (int)(($h - $sh) / 2); }
    }
    $tw = min((int)$o['w'], $sw);
    $th = (int)round($sh * $tw / $sw);
    $dst = imagecreatetruecolor($tw, $th);
    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $tw, $th, $sw, $sh);
    return $dst;
}

function save_output($im, string $path, string $fmt, int $q): void
{
    $dir = dirname($path);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $ok = $fmt === 'webp' ? imagewebp($im, $path, $q) : (imageinterlace($im, true) || true) && imagejpeg($im, $path, $q);
    if (!$ok) fail('Не получилось сохранить фото');
}

// Возвращает значение для поля товара: базовый путь без окончания (для набора размеров) или путь к файлу
function upload_image(string $kind, array $file, string $hint = ''): array
{
    $kinds = image_kinds();
    if (!isset($kinds[$kind])) fail('Неизвестный вид картинки');
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) fail('Файл не загрузился (код ' . ($file['error'] ?? '?') . ')');
    if (($file['size'] ?? 0) > 25 * 1024 * 1024) fail('Фото больше 25 МБ');
    $k = $kinds[$kind];
    $src = load_image($file['tmp_name']);
    // 20.12.2026: имя без цифр даты и кода (было 261220-3062a5.jpg): такое фото Яндекс Браузер не загружал, похоже, принимал за рекламу
    $bukvy = '';
    for ($i = 0; $i < 6; $i++) $bukvy .= 'bcdfghkmnprstvz'[random_int(0, 14)];
    $name = ($hint !== '' ? substr(slugify($hint), 0, 60) : 'tovar') . '-' . $bukvy;
    $base = trim($k['dir'], '/') . '/' . $name;
    $first = null;
    foreach ($k['outputs'] as $o) {
        $fmt = $o['fmt'] ?? 'jpg';
        $rel = $base . ($o['suffix'] ?? '') . '.' . $fmt;
        $im = render_output($src, $o);
        save_output($im, SITE_ROOT . '/' . $rel, $fmt, (int)($o['q'] ?? 80));
        $first = $first ?? $rel;
    }
    $value = ($k['value'] ?? 'base') === 'file' ? $first : $base;
    return ['value' => $value, 'thumb' => asset_url($kind, $value), 'w' => imagesx($src), 'h' => imagesy($src)];
}

// ссылка на превью для кабинета по шаблону из конфига: {base}-s.jpg и т. п.
function asset_url(string $kind, string $value): string
{
    $tpl = image_kinds()[$kind]['thumb'] ?? '{base}';
    return '../' . str_replace('{base}', $value, $tpl);
}
