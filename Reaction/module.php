<?php

return [
    'name'        => 'Реакции',
    'description' => 'Эмодзи-реакции под записями и комментариями, бесплатные и за игровую валюту',
    'version'     => '1.0.0',
    'requires'    => '14.12.0',
    'author'      => 'Vantuz',
    'email'       => 'admin@visavi.net',
    'homepage'    => 'https://visavi.net',

    'actions' => [
        '/admin/reactions'         => 'reaction::reaction.title',
        '/admin/reaction-settings' => 'reaction::reaction.settings',
    ],
];
