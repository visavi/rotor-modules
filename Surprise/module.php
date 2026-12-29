<?php

return [
    'name'        => 'Новогодний сюрприз',
    'description' => 'Итоги года пользователя и новогодний подарок: случайные монеты, баллы и репутация',
    'version'     => '1.2.1',
    'requires'    => '14.9.0',
    'author'      => 'Vantuz',
    'email'       => 'admin@visavi.net',
    'homepage'    => 'https://visavi.net',

    'actions' => [
        '/admin/surprise-settings' => 'surprise::surprise.settings',
    ],
];
