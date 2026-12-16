<?php
// Общие функции для Max и отметок заказов: используются в zayavka.php (новый заказ) и max-bot.php (нажатия кнопок).
// Ключ бота и получатели — в config.php в закрытой папке. Сам этот файл секретов не содержит.
declare(strict_types=1);

if (!function_exists('maxZapros')) {
    // Запрос к API Max. Сначала platform-api2 (если в закрытой папке есть сертификат Минцифры), иначе platform-api.
    function maxZapros(array $cfg, string $priv, string $metod, string $put, ?array $telo = null): array
    {
        $ca = $priv . '/russian_trusted_root_ca.pem';
        $kod = 0; $r = '';
        foreach ([['https://platform-api2.max.ru', is_readable($ca) ? $ca : null], ['https://platform-api.max.ru', null]] as [$base, $caFile]) {
            if ($base === 'https://platform-api2.max.ru' && !$caFile) continue;
            $c = curl_init($base . $put);
            $opt = [CURLOPT_CUSTOMREQUEST => $metod, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12,
                CURLOPT_HTTPHEADER => ['Authorization: ' . ($cfg['max_token'] ?? ''), 'Content-Type: application/json']];
            if ($telo !== null) $opt[CURLOPT_POSTFIELDS] = json_encode($telo, JSON_UNESCAPED_UNICODE);
            if ($caFile) $opt[CURLOPT_CAINFO] = $caFile;
            curl_setopt_array($c, $opt);
            $r = (string)curl_exec($c);
            $kod = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
            curl_close($c);
            if ($kod === 200) break;
        }
        return [$kod, $r];
    }

    // Кнопки под заказом. Нажатая кнопка отмечена галочкой, повторное нажатие снимает отметку.
    function maxKnopki(int $n, string $st): array
    {
        return [['type' => 'inline_keyboard', 'payload' => ['buttons' => [[
            ['type' => 'callback', 'text' => $st === 'done' ? '✓ Выполнен' : 'Выполнен', 'payload' => ($st === 'done' ? 'new:' : 'done:') . $n],
            ['type' => 'callback', 'text' => $st === 'cancel' ? '✕ Отменён' : 'Отменён', 'payload' => ($st === 'cancel' ? 'new:' : 'cancel:') . $n],
        ]]]]];
    }

    // Отметка заказа в statusy.json (тот же файл, что у страницы /zayavki/). $st: done, cancel или new (снять отметку)
    function zakazStatus(string $priv, int $n, string $st): void
    {
        $fh = fopen($priv . '/statusy.json', 'c+');
        flock($fh, LOCK_EX);
        $cur = json_decode((string)stream_get_contents($fh), true) ?: [];
        if ($st === 'done' || $st === 'cancel') $cur[(string)$n] = $st; else unset($cur[(string)$n]);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($cur));
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}
