<?php
/**
 * Скопируйте этот файл в config/config.php и заполните значения.
 * Файл config/config.php лежит ВНЕ public_html и не должен попадать в репозиторий.
 */
return [
    'timezone' => 'Europe/Moscow',

    'db' => [
        'host'    => 'localhost',
        'name'    => 'u0000000_fotoarhiv',
        'user'    => 'u0000000_user',
        'pass'    => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],

    // Тексты сайта (название, логотип, заголовок и подзаголовок главной) хранятся в таблице settings
    // и редактируются в админке: /admin/settings.php

    'uploads' => [
        'max_file_size' => 25 * 1024 * 1024,
        'allowed_ext'   => ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'],
        'thumb_size'    => 400,
        'medium_size'   => 1920,
        'quality'       => 75,
    ],

    // Документы (страница «Записки» → вкладка «Документы»). Блок необязательный:
    // без него действуют значения по умолчанию — PDF/JPG/PNG, до 15 МБ.
    'documents' => [
        'max_file_size' => 15 * 1024 * 1024,
        'allowed_ext'   => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

    'storage' => [
        // s3    — оригиналы в S3 на Reg.ru (основной режим)
        // local — оригиналы в public_html/uploads/photos/original (запасной режим / отладка)
        'driver' => 's3',

        's3' => [
            'endpoint'   => 'https://s3.regru.cloud', // Reg.ru Object Storage
            'region'     => 'ru-1',                   // регион Reg.ru S3
            'bucket'     => 'fotoushakov',            // бакет создан, 40 ГБ
            'key'        => '',                       // access key — вписать только в config/config.php
            'secret'     => '',                       // secret key — вписать только в config/config.php
            'prefix'     => 'original',               // ключ объекта: original/YYYY/<ab>/<hash>.<ext>
            'path_style' => true,                     // https://s3.regru.cloud/<bucket>/<key>
            'timeout'    => 60,
        ],
    ],
];
