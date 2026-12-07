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
use SmartPark\Services\ObavijestiServis;

final class ObavijestiController extends Kontroler
{
    // ---- javno: samo objavljene ----

    public function popis(Request $zahtjev): Response
    {
        $paginacija = Paginacija::izZahtjeva($zahtjev);
        $v = new Validator($zahtjev->query, true);
        $filtri = [
            'pretraga'        => $v->tekst('pretraga', 0, 100, false),
            'kategorija_id'   => $v->id('kategorija_id', false),
            'parkiraliste_id' => $v->id('parkiraliste_id', false),
        ];
        $v->provjeri();

        [$redovi, $ukupno] = $this->app->obavijestiRepo()->javniPopis($filtri, $paginacija->poStranici, $paginacija->offset());

        return Response::popis(array_map([Prikaz::class, 'obavijest'], $redovi), $paginacija->meta($ukupno));
    }

    /** @param array{id: int} $p */
    public function detalji(Request $zahtjev, array $p): Response
    {
        $o = $this->app->obavijestiRepo()->nadjiJavnu($p['id']);
        if ($o === null) {
            throw HttpException::nijePronadeno('Obavijest ne postoji.');
        }

        return Response::podaci(Prikaz::obavijest($o));
    }

    /** @param array{datoteka: string} $p */
    public function slika(Request $zahtjev, array $p): Response
    {
        $s = $this->app->slikeServis()->zaPosluzivanje($p['datoteka'], $this->auth()->korisnik());

        return Response::datoteka($s['putanja'], $s['mime'], $s['javno']);
    }

    // ---- CMS: radnik (vlastite) i administrator (sve) ----

    public function cmsPopis(Request $zahtjev): Response
    {
        $korisnik = $this->auth()->zahtijevajUlogu(Auth::RADNIK, Auth::ADMIN);
        $paginacija = Paginacija::izZahtjeva($zahtjev);
        $v = new Validator($zahtjev->query, true);
        $filtri = [
            'status'        => $v->izbor('status', ObavijestiServis::STATUSI, false),
            'pretraga'      => $v->tekst('pretraga', 0, 100, false),
            'kategorija_id' => $v->id('kategorija_id', false),
            'autor_id'      => $v->id('autor_id', false),
        ];
        $v->provjeri();
        if ($korisnik['uloga'] !== Auth::ADMIN) {
            $filtri['autor_id'] = (int) $korisnik['id'];
        }

        [$redovi, $ukupno] = $this->app->obavijestiRepo()->cmsPopis($filtri, $paginacija->poStranici, $paginacija->offset());

        return Response::popis(array_map([Prikaz::class, 'obavijestCms'], $redovi), $paginacija->meta($ukupno));
    }

    /** @param array{id: int} $p */
    public function cmsDetalji(Request $zahtjev, array $p): Response
    {
        $korisnik = $this->auth()->zahtijevajUlogu(Auth::RADNIK, Auth::ADMIN);

        return Response::podaci(Prikaz::obavijestCms($this->app->obavijestiServis()->zaUredjivanje($korisnik, $p['id'])));
    }

    public function stvori(Request $zahtjev): Response
    {
        $korisnik = $this->auth()->zahtijevajUlogu(Auth::RADNIK, Auth::ADMIN);

        return Response::podaci(Prikaz::obavijestCms($this->app->obavijestiServis()->stvori($korisnik, $zahtjev->json())), 201);
    }

    /** @param array{id: int} $p */
    public function uredi(Request $zahtjev, array $p): Response
    {
        $korisnik = $this->auth()->zahtijevajUlogu(Auth::RADNIK, Auth::ADMIN);

        return Response::podaci(Prikaz::obavijestCms($this->app->obavijestiServis()->uredi($korisnik, $p['id'], $zahtjev->json())));
    }

    /** @param array{id: int} $p */
    public function obrisi(Request $zahtjev, array $p): Response
    {
        $korisnik = $this->auth()->zahtijevajUlogu(Auth::RADNIK, Auth::ADMIN);
        $this->app->obavijestiServis()->obrisi($korisnik, $p['id']);

        return Response::bezSadrzaja();
    }

    /** @param array{id: int} $p */
    public function postaviSliku(Request $zahtjev, array $p): Response
    {
        $korisnik = $this->auth()->zahtijevajUlogu(Auth::RADNIK, Auth::ADMIN);
        $this->app->obavijestiServis()->zaUredjivanje($korisnik, $p['id']); // vlasništvo

        $datoteka = $zahtjev->datoteke['slika'] ?? null;
        $this->app->slikeServis()->postavi(
            $korisnik,
            $p['id'],
            is_array($datoteka) ? $datoteka : null,
            (int) ($zahtjev->zaglavlje('content-length') ?? 0),
        );

        return Response::podaci(Prikaz::obavijestCms($this->app->obavijestiRepo()->nadji($p['id'])));
    }

    /** @param array{id: int} $p */
    public function ukloniSliku(Request $zahtjev, array $p): Response
    {
        $korisnik = $this->auth()->zahtijevajUlogu(Auth::RADNIK, Auth::ADMIN);
        $this->app->obavijestiServis()->zaUredjivanje($korisnik, $p['id']);
        $this->app->slikeServis()->ukloni($korisnik, $p['id']);

        return Response::bezSadrzaja();
    }
}
