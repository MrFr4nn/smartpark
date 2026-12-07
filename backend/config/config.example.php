<?php

declare(strict_types=1);

// Primjer konfiguracije. Kopirati u config.local.php (ista mapa) i upisati vlastite vrijednosti.
// config.local.php se ne commita (.gitignore). Vrijednosti koje se ne navedu u config.local.php
// preuzimaju se iz ove datoteke.

return [
    'db' => [
        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => 'smartpark',
        'user'     => 'smartpark',
        'password' => '',
    ],

    'app' => [
        'vremenska_zona' => 'Europe/Zagreb',
        // true na javnoj instalaciji s HTTPS-om (kolačić sesije dobiva oznaku Secure)
        'https'          => false,
        // demo način: administrator smije simulirati kvar vanjskog servisa (?simuliraj=...)
        'demo'           => false,
    ],

    'upload' => [
        'max_bajtova'   => 2 * 1024 * 1024,
        'max_dimenzija' => 4000,
    ],

    'vanjski' => [
        'nominatim' => [
            'url'        => 'https://nominatim.openstreetmap.org/search',
            // Pravila korištenja traže User-Agent koji identificira aplikaciju.
            // Kontakt (e-mail) upisati samo u config.local.php.
            'user_agent' => 'SmartPark/1.0 (studentski projekt, TVZ)',
            'email'      => '',
            'timeout'    => 5,
        ],
        'open_meteo' => [
            'url'          => 'https://api.open-meteo.com/v1/forecast',
            'timeout'      => 5,
            'cache_minuta' => 30,
        ],
    ],
];
