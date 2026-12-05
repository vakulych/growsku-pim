<?php

return [
    'app_name' => 'SKAY.UA Catalog Manager',
    'base_url' => '',

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'skay_catalog',
        'user'    => 'skay_user',
        'pass'    => 'change-me',
        'charset' => 'utf8mb4',
    ],

    'auto_install' => true,

    'default_admin' => [
        'login'    => 'admin',
        'password' => 'admin',
    ],

    'upload_max_bytes' => 200 * 1024 * 1024,

    'storage' => [
        'uploads' => __DIR__ . '/storage/uploads',
        'exports' => __DIR__ . '/storage/exports',
    ],

    'app_secret' => 'CHANGE-ME-TO-A-LONG-RANDOM-STRING',
];
