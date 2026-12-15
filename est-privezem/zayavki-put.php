<?php
// Где лежит закрытая папка с заказами и config.php. Она ВНЕ папки сайта (~/www/estprivezem.ru),
// рядом с ней: ~/www/zayavki-private-estprivezem. Браузер до неё не достаёт.
return dirname(__DIR__) . '/zayavki-private-estprivezem';
