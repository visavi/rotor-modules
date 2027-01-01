<?php

return [
    'name'        => 'Персональные данные',
    'description' => 'Согласие на обработку персональных данных при регистрации на сайте, через соцсети и API: текст согласия с историей версий и хранение факта согласия, политика обработки данных, уведомление о cookie',
    'version'     => '1.2.0',
    'requires'    => '14.9.0',
    'author'      => 'Vantuz',
    'email'       => 'admin@visavi.net',
    'homepage'    => 'https://visavi.net',

    // Приложение по разделу privacy в /api/config рисует галочку согласия со ссылкой на страницу /privacy сайта
    'api' => [
        'privacy' => [
            'required' => true,
        ],
    ],

    'actions' => [
        '/admin/privacy' => 'privacy::privacy.admin_title',
    ],
];
