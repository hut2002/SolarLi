<?php
declare(strict_types=1);

return [
    'woo_base_url' => 'https://twoj-sklep.pl',
    'woo_consumer_key' => 'ck_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
    'woo_consumer_secret' => 'cs_xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',

    'test_token' => 'replace_me_random_token',

    'db' => [
        'host' => '127.0.0.1',
        'name' => 'solarli',
        'user' => 'solarli_user',
        'pass' => 'replace_me',
        'charset' => 'utf8mb4',
    ],

    'allegro' => [
        'api_base' => 'https://api.allegro.pl.allegrosandbox.pl',
        'auth_base' => 'https://allegro.pl.allegrosandbox.pl/auth/oauth',
        'client_id' => 'replace_me',
        'client_secret' => 'replace_me',
        'accept' => 'application/vnd.allegro.public.v1+json',
        'lang' => 'pl-PL',
    ],

    'shoper' => [
        'base_url' => 'https://twoj-sklep.shoparena.pl',
        'client_id' => 'replace_me',
        'token' => 'replace_me',
        'timeout_sec' => 30,
        'products_max_pages_per_run' => 1,
        'stocks_max_pages_per_run' => 1,
        'images_max_pages_per_run' => 3,
        'build_products_limit' => 50,
    ],

    'allegro_pricing' => [
        'margin_multiplier' => 1.20,
        'vat_multiplier' => 1.23,
        'commission_multiplier' => 1.08,
    ],
];
