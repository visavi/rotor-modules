<?php

use Illuminate\Support\Facades\DB;
use Modules\Photo\Models\Photo;
use Modules\Photo\Observers\PhotoObserver;

return [
    'name'        => 'Галерея',
    'description' => 'Галерея фотографий пользователей с альбомами и комментариями',
    'version'     => '1.5.1',
    'requires'    => '14.12.0',
    'author'      => 'Vantuz',
    'email'       => 'admin@visavi.net',
    'homepage'    => 'https://visavi.net',

    'models' => [
        Photo::class => [
            'label'  => 'photo::photos.photos',
            'search' => ['view' => 'photo::search/_photos'],
            'feed'   => ['with' => ['user', 'files'], 'view' => 'photo::feeds/_photos'],
            'upload' => 'media',
            'rating' => true,
            'stat'   => true,
        ],
    ],

    'observers' => [
        Photo::class => PhotoObserver::class,
    ],

    'actions' => [
        '/admin/photos'         => 'photo::photos.photos',
        '/admin/photo-settings' => 'photo::photos.settings',
    ],

    'restatement' => [
        'photos' => function () {
            DB::update('update photos set count_comments = (select count(*) from comments where relate_type = "' . Photo::$morphName . '" and photos.id = comments.relate_id)');
        },
    ],
];
