<?php

declare(strict_types=1);

// Sve rute API-ja (relativno na /api/v1). Ovlasti se provjeravaju u kontrolerima i servisima;
// CSRF token se provjerava za svaki POST, PUT, PATCH i DELETE (App::izvrsi).
// Dokumentacija: docs/api.md

use SmartPark\Controllers\AdminController;
use SmartPark\Controllers\AuthController;
use SmartPark\Controllers\KategorijeController;
use SmartPark\Controllers\ObavijestiController;
use SmartPark\Controllers\ParkiralistaController;
use SmartPark\Controllers\ParkiranjaController;
use SmartPark\Controllers\RezervacijeController;
use SmartPark\Controllers\StatistikaController;
use SmartPark\Core\Router;

return static function (Router $r): void {
    // prijava, registracija i profil
    $r->get('/auth/csrf', [AuthController::class, 'csrf']);
    $r->post('/auth/registracija', [AuthController::class, 'registracija']);
    $r->post('/auth/prijava', [AuthController::class, 'prijava']);
    $r->post('/auth/odjava', [AuthController::class, 'odjava']);
    $r->get('/auth/ja', [AuthController::class, 'ja']);
    $r->patch('/profil', [AuthController::class, 'urediProfil']);
    $r->put('/profil/lozinka', [AuthController::class, 'promijeniLozinku']);

    // parkirališta, mjesta, cjenici, dostupnost, prognoza
    $r->get('/parkiralista', [ParkiralistaController::class, 'popis']);
    $r->get('/parkiralista/gradovi', [ParkiralistaController::class, 'gradovi']);
    $r->get('/parkiralista/{id}', [ParkiralistaController::class, 'detalji']);
    $r->get('/parkiralista/{id}/mjesta', [ParkiralistaController::class, 'mjesta']);
    $r->get('/parkiralista/{id}/dostupnost', [ParkiralistaController::class, 'dostupnost']);
    $r->get('/parkiralista/{id}/cjenici', [ParkiralistaController::class, 'cjenici']);
    $r->get('/parkiralista/{id}/vrijeme', [ParkiralistaController::class, 'vrijeme']);
    $r->post('/parkiralista', [ParkiralistaController::class, 'stvori']);
    $r->patch('/parkiralista/{id}', [ParkiralistaController::class, 'uredi']);
    $r->delete('/parkiralista/{id}', [ParkiralistaController::class, 'obrisi']);
    $r->post('/parkiralista/{id}/geokodiraj', [ParkiralistaController::class, 'geokodiraj']);
    $r->post('/parkiralista/{id}/mjesta', [ParkiralistaController::class, 'dodajMjesto']);
    $r->patch('/mjesta/{id}', [ParkiralistaController::class, 'urediMjesto']);
    $r->post('/parkiralista/{id}/cjenici', [ParkiralistaController::class, 'dodajCjenik']);

    // rezervacije
    $r->get('/rezervacije', [RezervacijeController::class, 'popis']);
    $r->get('/rezervacije/{id}', [RezervacijeController::class, 'detalji']);
    $r->post('/rezervacije', [RezervacijeController::class, 'stvori']);
    $r->post('/rezervacije/{id}/otkazivanje', [RezervacijeController::class, 'otkazi']);

    // ulaz, izlaz i obračun
    $r->get('/parkiranja', [ParkiranjaController::class, 'popis']);
    $r->get('/parkiranja/troskovi', [ParkiranjaController::class, 'troskovi']);
    $r->post('/parkiranja', [ParkiranjaController::class, 'ulaz']);
    $r->post('/parkiranja/{id}/izlaz', [ParkiranjaController::class, 'izlaz']);

    // obavijesti: javno (samo objavljene) i CMS
    $r->get('/obavijesti', [ObavijestiController::class, 'popis']);
    $r->get('/obavijesti/{id}', [ObavijestiController::class, 'detalji']);
    $r->get('/slike/{datoteka}', [ObavijestiController::class, 'slika']);
    $r->get('/cms/obavijesti', [ObavijestiController::class, 'cmsPopis']);
    $r->get('/cms/obavijesti/{id}', [ObavijestiController::class, 'cmsDetalji']);
    $r->post('/obavijesti', [ObavijestiController::class, 'stvori']);
    $r->patch('/obavijesti/{id}', [ObavijestiController::class, 'uredi']);
    $r->delete('/obavijesti/{id}', [ObavijestiController::class, 'obrisi']);
    $r->post('/obavijesti/{id}/slika', [ObavijestiController::class, 'postaviSliku']);
    $r->delete('/obavijesti/{id}/slika', [ObavijestiController::class, 'ukloniSliku']);

    // kategorije
    $r->get('/kategorije', [KategorijeController::class, 'popis']);
    $r->post('/kategorije', [KategorijeController::class, 'stvori']);
    $r->patch('/kategorije/{id}', [KategorijeController::class, 'uredi']);
    $r->delete('/kategorije/{id}', [KategorijeController::class, 'obrisi']);

    // administracija korisnika i dnevnik
    $r->get('/korisnici', [AdminController::class, 'korisnici']);
    $r->get('/korisnici/{id}', [AdminController::class, 'korisnik']);
    $r->patch('/korisnici/{id}', [AdminController::class, 'urediKorisnika']);
    $r->get('/uloge', [AdminController::class, 'uloge']);
    $r->get('/dnevnik', [AdminController::class, 'dnevnik']);

    // statistika
    $r->get('/statistika/zauzetost', [StatistikaController::class, 'zauzetost']);
    $r->get('/statistika/prihodi', [StatistikaController::class, 'prihodi']);
    $r->get('/statistika/potraznja', [StatistikaController::class, 'potraznja']);
};
