<?php

return [
    'name'        => 'Новогоднее настроение',
    'description' => 'Снег, гирлянда, шапки на логотипе и аватарах, отсчёт до Нового года, салют и сугроб. Включается и выключается сам по датам',
    'version'     => '1.0.1',
    'requires'    => '14.9.0',
    'author'      => 'Vantuz',
    'email'       => 'admin@visavi.net',
    'homepage'    => 'https://visavi.net',

    'actions' => [
        '/admin/new-year-settings' => 'new_year::new_year.settings',
    ],
];
