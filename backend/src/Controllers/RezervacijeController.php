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
use SmartPark\Services\RezervacijeServis;

final class RezervacijeController extends Kontroler
{
    public function popis(Request $zahtjev): Response
    {
        $korisnik = $this->auth()->zahtijevajPrijavu();
        $osoblje = in_array($korisnik['uloga'], [Auth::RADNIK, Auth::ADMIN], true);
        $paginacija = Paginacija::izZahtjeva($zahtjev);

        $v = new Validator($zahtjev->query, true);
        $filtri = [
            'status'          => $v->izbor('status', RezervacijeServis::STATUSI, false),
            'parkiraliste_id' => $v->id('parkiraliste_id', false),
            'od'              => $v->datum('od'),
            'do'              => $v->datum('do'),
            'korisnik_id'     => $osoblje ? $v->id('korisnik_id', false) : null,
        ];
        $v->provjeri();
        if (!$osoblje) {
            $filtri['korisnik_id'] = (int) $korisnik['id']; // korisnik vidi samo svoje rezervacije
        }

        $repo = $this->app->rezervacijeRepo();
        $repo->oznaciIstekle();
        [$redovi, $ukupno] = $repo->popis($filtri, $paginacija->poStranici, $paginacija->offset());

        return Response::popis(
            array_map(static fn (array $r) => Prikaz::rezervacija($r, RezervacijeServis::mozeOtkazati($korisnik, $r)), $redovi),
            $paginacija->meta($ukupno),
        );
    }

    /** @param array{id: int} $p */
    public function detalji(Request $zahtjev, array $p): Response
    {
        $korisnik = $this->auth()->zahtijevajPrijavu();
        $repo = $this->app->rezervacijeRepo();
        $repo->oznaciIstekle();
        $r = $repo->nadji($p['id']);
        if ($r === null) {
            throw HttpException::nijePronadeno('Rezervacija ne postoji.');
        }
        if (!RezervacijeServis::smijeVidjeti($korisnik, $r)) {
            throw HttpException::zabranjeno('Ovo nije vaša rezervacija.');
        }

        return Response::podaci(Prikaz::rezervacija($r, RezervacijeServis::mozeOtkazati($korisnik, $r)));
    }

    public function stvori(Request $zahtjev): Response
    {
        $korisnik = $this->auth()->zahtijevajPrijavu();
        $r = $this->app->rezervacijeServis()->stvori($korisnik, $zahtjev->json());

        return Response::podaci(Prikaz::rezervacija($r, RezervacijeServis::mozeOtkazati($korisnik, $r)), 201);
    }

    /** @param array{id: int} $p */
    public function otkazi(Request $zahtjev, array $p): Response
    {
        $korisnik = $this->auth()->zahtijevajPrijavu();
        $r = $this->app->rezervacijeServis()->otkazi($korisnik, $p['id']);

        return Response::podaci(Prikaz::rezervacija($r, false));
    }
}
