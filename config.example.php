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

        // UWAGA: klucz czytany takze przez cron/shoper_fetch_option_values.php
        // jako wlasny fallback. Fetcher stockow go ignoruje, ale usuniecie klucza
        // po cichu zmieni zachowanie option_values.
        'stocks_max_pages_per_run' => 1,

        // IGNOROWANY od sweepu IMAGES — sweep jest zawsze pelny, od strony 1.
        // Wartosc trafia do sys_sync_runs.meta jako images_max_pages_per_run_ignored.
        'images_max_pages_per_run' => 3,

        // --- Sweep IMAGES (cron/shoper_fetch_product_images.php) ---
        // UWAGA na asymetrie tego szablonu: sweepy PRODUCTS i STOCKS maja ANALOGICZNE
        // klucze (products_max_pages_hard_cap / products_sweep_budget_sec /
        // products_min_coverage_ratio oraz stocks_*), ktorych tu jeszcze NIE MA.
        // Brak wpisu ponizej nie znaczy, ze dana encja nie ma progu — znaczy, ze szablon
        // jeszcze go nie dokumentuje. Uzupelnienie obu kompletow to osobna pozycja backlogu.
        // Ponizsze wartosci sa TOZSAME z domyslnymi zaszytymi w skrypcie.
        // Bez tych kluczy skrypt dziala tak samo — sa tu po to, zeby operator
        // wiedzial, gdzie mieszka prog, gdy zobaczy FAIL reason=COVERAGE_DROP.
        //
        // 143 strony zmierzone 2026-08-11 (10 pozycji na strone, brak parametru limit).
        'images_max_pages_hard_cap' => 250,
        // 143 strony x ok. 2.5 s = ok. 360 s; 900 s daje zapas na wolniejsze API.
        'images_sweep_budget_sec' => 900,
        // Minimalne pokrycie sweepu wzgledem baseline. NIE obnizac w reakcji
        // na COVERAGE_DROP — to sygnal problemu z pokryciem, nie za ciasny prog.
        'images_min_coverage_ratio' => 0.9,

        'build_products_limit' => 50,
    ],

    // --- Workflow tożsamości / MPN (cron/identity_mpn_run.php) ---
    // Brak któregokolwiek klucza = runner kończy się STOP (exit 2) bez pracy.
    'identity' => [
        // ścieżka binarki pdftotext (poppler) na hostingu
        'pdftotext_bin' => '/usr/bin/pdftotext',
        // host sklepu dostawcy (kotwica zaufania dla PDF-ów przypiętych do produktów); host z permalinków RAW
        // musi być IDENTYCZNY — inaczej przebieg nie pobiera załączników i nie publikuje niczego
        'storefront_host' => 'sklep-dostawcy.example',
    ],

    'allegro_pricing' => [
        'margin_multiplier' => 1.20,
        'vat_multiplier' => 1.23,
        'commission_multiplier' => 1.08,
    ],
];
