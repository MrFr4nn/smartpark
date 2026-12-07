<?php

declare(strict_types=1);

namespace SmartPark\Controllers;

use SmartPark\Core\Auth;
use SmartPark\Core\HttpException;
use SmartPark\Core\Paginacija;
use SmartPark\Core\Request;
use SmartPark\Core\Response;
use SmartPark\Core\Validator;
use SmartPark\Prikaz\Prikaz;
use SmartPark\Services\KorisniciServis;

/** Administracija korisnika i dnevnik aktivnosti (samo administrator). */
final class AdminController extends Kontroler
{
    public function korisnici(Request $zahtjev): Response
    {
        $this->auth()->zahtijevajUlogu(Auth::ADMIN);
        $paginacija = Paginacija::izZahtjeva($zahtjev);
        $v = new Validator($zahtjev->query, true);
        $filtri = [
            'pretraga' => $v->tekst('pretraga', 0, 100, false),
            'uloga'    => $v->izbor('uloga', KorisniciServis::ULOGE, false),
            'aktivan'  => $v->logicki('aktivan', false),
        ];
        $v->provjeri();

        [$redovi, $ukupno] = $this->app->korisnici()->popis($filtri, $paginacija->poStranici, $paginacija->offset());

        return Response::popis(array_map([Prikaz::class, 'korisnik'], $redovi), $paginacija->meta($ukupno));
    }

    /** @param array{id: int} $p */
    public function korisnik(Request $zahtjev, array $p): Response
    {
        $this->auth()->zahtijevajUlogu(Auth::ADMIN);
        $k = $this->app->korisnici()->nadji($p['id']);
        if ($k === null) {
            throw HttpException::nijePronadeno('Korisnik ne postoji.');
        }

        return Response::podaci(Prikaz::korisnik($k) + $this->app->korisnici()->brojevi($p['id']));
    }

    /** @param array{id: int} $p */
    public function urediKorisnika(Request $zahtjev, array $p): Response
    {
        $admin = $this->auth()->zahtijevajUlogu(Auth::ADMIN);

        return Response::podaci(Prikaz::korisnik($this->app->korisniciServis()->uredi($admin, $p['id'], $zahtjev->json())));
    }

    public function uloge(Request $zahtjev): Response
    {
        $this->auth()->zahtijevajUlogu(Auth::ADMIN);

        return Response::podaci(array_map(
            static fn (array $u) => ['id' => (int) $u['id'], 'naziv' => $u['naziv']],
            $this->app->korisnici()->uloge(),
        ));
    }

    public function dnevnik(Request $zahtjev): Response
    {
        $this->auth()->zahtijevajUlogu(Auth::ADMIN);
        $paginacija = Paginacija::izZahtjeva($zahtjev);
        $v = new Validator($zahtjev->query, true);
        $filtri = [
            'radnja'      => $v->tekst('radnja', 0, 50, false),
            'entitet'     => $v->tekst('entitet', 0, 50, false),
            'korisnik_id' => $v->id('korisnik_id', false),
            'od'          => $v->datum('od'),
            'do'          => $v->datum('do'),
        ];
        $v->provjeri();

        [$redovi, $ukupno] = $this->app->dnevnikRepo()->popis($filtri, $paginacija->poStranici, $paginacija->offset());

        return Response::popis(array_map([Prikaz::class, 'dnevnik'], $redovi), $paginacija->meta($ukupno));
    }
}
