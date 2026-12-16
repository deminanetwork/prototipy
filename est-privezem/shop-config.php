<?php
/* Настройки кабинета магазина «есть привезём» (estprivezem.ru/admin/).
   Движок кабинета — из курса (kabinet-magazina), связь с сайтом — shop-adapter.php.
   Заказы кабинет НЕ принимает: их принимает zayavka.php (сервер, Max, почта, страница /zayavki/).
   Секретов здесь нет. Папка данных — ../shop-data-estprivezem, то есть рядом с папкой сайта, вне доступа из браузера. */
return [
    'name' => 'есть привезём',
    'site_url' => 'https://estprivezem.ru',
    'data_dir' => getenv('SHOP_DATA') ?: '../shop-data-estprivezem',
    'adapter' => 'shop-adapter.php',
    'timezone' => 'Europe/Saratov',
    'modules' => ['products', 'cats', 'settings'],     // без заказов и промокодов — так согласовано
    'orders_link' => '../zayavki/',                    // пункт меню «Заказы» ведёт на нашу страницу заказов
    'new_label' => 'На главной',                       // отметка «показать на главной» вместо «Новинка»
    'settings_notify' => false,                        // уведомления о заказах идут в Max из zayavka.php, Telegram не нужен
    // подсказка у выбора роли в «Доступах». Права ролей — MANAGER_MODULES в admin/lib/auth.php
    'role_hint' => 'Менеджер меняет только товары и разделы: заказы, настройки и доступы он не видит. Владелец видит всё. Владельцев может быть несколько',
    'order_prefix' => 'EP',
    'stock_mode' => 'bool',

    'product' => [
        'title' => 'name', 'priceKey' => 'price', 'catKey' => 'cat', 'newKey' => 'home',
        'thumb' => ['photo'],
        'fields' => [
            ['key' => 'name', 'type' => 'text', 'label' => 'Название', 'required' => true, 'group' => 'Основное', 'max' => 80],
            ['key' => 'cat', 'type' => 'select', 'label' => 'Раздел', 'options' => 'cats', 'required' => true, 'group' => 'Основное'],
            ['key' => 'origin', 'type' => 'text', 'label' => 'Страна или регион', 'group' => 'Основное', 'max' => 60,
             'hint' => 'Подпись под названием, например «Израиль» или «РФ, Краснодар». Можно оставить пустым'],
            ['key' => 'price', 'type' => 'money', 'label' => 'Цена, ₽', 'required' => true, 'group' => 'Цена и наличие'],
            ['key' => 'unit', 'type' => 'select', 'label' => 'Цена за', 'required' => true, 'group' => 'Цена и наличие',
             'options' => [['kg', '1 кг (на сайте шаг 0,5 кг)'], ['pcs', '1 штуку'], ['bunch', '1 пучок'], ['pack', '1 упаковку']]],
            ['key' => 'pack', 'type' => 'text', 'label' => 'Фасовка', 'group' => 'Цена и наличие', 'max' => 40,
             'hint' => 'Например «350 г» для упаковки, «≈ 2 кг» для штуки или «70 г» для пучка. Можно оставить пустым'],
            ['key' => 'soldOut', 'type' => 'bool', 'label' => 'Нет в наличии', 'group' => 'Цена и наличие',
             'hint' => 'Товар останется на сайте с пометкой «Нет в наличии», купить его нельзя'],
            ['key' => 'hidden', 'type' => 'bool', 'label' => 'Скрыть с сайта', 'group' => 'Цена и наличие',
             'hint' => 'Товар останется в кабинете, но покупатели его не увидят. Удобно для сезонных товаров'],
            ['key' => 'local', 'type' => 'bool', 'label' => 'Местное', 'group' => 'Отметки',
             'hint' => 'Плашка «Местное» на карточке и фильтр «Местное» в каталоге'],
            ['key' => 'home', 'type' => 'bool', 'label' => 'Показать на главной', 'group' => 'Отметки',
             'hint' => 'Товар попадёт в блок «Сегодня на прилавке» на главной странице'],
            ['key' => 'photo', 'type' => 'image', 'label' => 'Фото', 'kind' => 'photo', 'group' => 'Фото',
             'hint' => 'Любое фото: кабинет сам обрежет его в квадрат по центру. Без фото на сайте будет значок'],
        ],
    ],

    'collections' => [
        'cats' => [
            ['key' => 'name', 'type' => 'text', 'label' => 'Название', 'required' => true, 'max' => 60],
            ['key' => 'short', 'type' => 'text', 'label' => 'Короткое название для телефона', 'max' => 30,
             'hint' => 'Если полное не помещается на плитке главной в телефоне. Можно оставить пустым'],
        ],
    ],
    'labels' => ['cats' => 'Разделы'],

    // фото товаров: квадрат 800 × 800, JPG — как уже лежащие на сайте img/t/<id>.jpg
    'images' => [
        'photo' => ['dir' => 'img/t', 'value' => 'file', 'thumb' => '{base}', 'full' => '{base}', 'outputs' => [
            ['suffix' => '', 'w' => 800, 'crop' => [1, 1], 'fmt' => 'jpg', 'q' => 82],
        ]],
    ],

    'order_name_key' => 'name',
    'order_fields' => [],
    'tg_fields' => [],
    'promo_rules' => [],

    // «Настройки»: условия доставки и контакты. Адаптер отдаёт их сайту, а zayavka.php считает по ним заказ
    'settings' => [
        ['title' => 'Условия доставки', 'fields' => [
            ['key' => 'min', 'type' => 'money', 'label' => 'Минимальный заказ, ₽', 'placeholder' => '900'],
            ['key' => 'free', 'type' => 'money', 'label' => 'Бесплатная доставка от, ₽', 'placeholder' => '2000'],
            ['key' => 'jub', 'type' => 'money', 'label' => 'Доставка по Юбилейному, ₽', 'placeholder' => '99'],
            ['key' => 'city', 'type' => 'money', 'label' => 'Доставка по другим районам Саратова, ₽', 'placeholder' => '199',
             'hint' => 'Поменяли цены доставки — поправьте и оферту, пункт 5.3: там они написаны текстом'],
        ]],
        ['title' => 'Утренний интервал доставки', 'fields' => [
            ['key' => 's1from', 'type' => 'text', 'label' => 'С', 'placeholder' => '10:00'],
            ['key' => 's1to', 'type' => 'text', 'label' => 'До', 'placeholder' => '14:00'],
            ['key' => 's1until', 'type' => 'text', 'label' => 'Заказ на сегодня принимаем до', 'placeholder' => '13:00',
             'hint' => 'Время пишите так: 9:00 или 13:30. Если поле пустое или с ошибкой, на сайте останется прежнее время'],
        ]],
        ['title' => 'Вечерний интервал доставки', 'fields' => [
            ['key' => 's2from', 'type' => 'text', 'label' => 'С', 'placeholder' => '16:00'],
            ['key' => 's2to', 'type' => 'text', 'label' => 'До', 'placeholder' => '20:00'],
            ['key' => 's2until', 'type' => 'text', 'label' => 'Заказ на сегодня принимаем до', 'placeholder' => '19:00'],
        ]],
        ['title' => 'Контакты на сайте', 'fields' => [
            ['key' => 'phone', 'type' => 'text', 'label' => 'Телефон', 'placeholder' => '8 933 982-40-41',
             'hint' => 'Меняется в шапке, подвале и на кнопках «Позвонить». В оферте и политике телефон написан текстом — его правим отдельно'],
            ['key' => 'open', 'type' => 'text', 'label' => 'Работаем с', 'placeholder' => '8:00'],
            ['key' => 'close', 'type' => 'text', 'label' => 'Работаем до', 'placeholder' => '20:00'],
        ]],
    ],
];
