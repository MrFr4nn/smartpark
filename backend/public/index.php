<?php

declare(strict_types=1);

// Jedina javno dostupna PHP datoteka (front controller).
// Svi zahtjevi prema /api/v1/... dolaze ovdje; ostatak koda je izvan javne mape.

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo '{"greska":{"kod":"GRESKA_POSLUZITELJA","poruka":"Poslužitelj nije ispravno postavljen."}}';
    exit;
}
require $autoload;

(new SmartPark\Core\App(dirname(__DIR__)))->obradi();
