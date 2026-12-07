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

final class ParkiranjaController extends Kontroler
{
    public function popis(Request $zahtjev): Response
    {
        $korisnik = $this->auth()->zahtijevajPrijavu();
        $osoblje = in_array($korisnik['uloga'], [Auth::RADNIK, Auth::ADMIN], true);
        $paginacija = Paginacija::izZahtjeva($zahtjev);

        $v = new Validator($zahtjev->query, true);
        $filtri = [
            'stanje'          => $v->izbor('stanje', ['aktivno', 'zavrseno'], false),
            'parkiraliste_id' => $v->id('parkiraliste_id', false),
            'od'              => $v->datum('od'),
            'do'              => $v->datum('do'),
            'registracija'    => $osoblje ? $v->tekst('registracija', 0, 15, false) : null,
            'korisnik_id'     => $osoblje ? $v->id('korisnik_id', false) : null,
        ];
        $v->provjeri();
        if (!$osoblje) {
            $filtri['korisnik_id'] = (int) $korisnik['id']; // korisnik vidi samo vlastitu povijest
        }

        [$redovi, $ukupno, $iznos] = $this->app->parkiranjaRepo()->popis($filtri, $paginacija->poStranici, $paginacija->offset());

        return Response::popis(
            array_map([Prikaz::class, 'parkiranje'], $redovi),
            $paginacija->meta($ukupno) + ['ukupni_iznos' => $iznos],
        );
    }

    public function troskovi(Request $zahtjev): Response
    {
        $korisnik = $this->auth()->zahtijevajPrijavu();
        $korisnikId = (int) $korisnik['id'];

        $v = new Validator($zahtjev->query, true);
        $trazeni = $v->id('korisnik_id', false);
        $v->provjeri();
        if ($trazeni !== null && $trazeni !== $korisnikId) {
            if ($korisnik['uloga'] !== Auth::ADMIN) {
                throw HttpException::zabranjeno('Možete vidjeti samo vlastite troškove.');
            }
            $korisnikId = $trazeni;
        }

        return Response::podaci($this->app->parkiranjaRepo()->troskovi($korisnikId));
    }

    public function ulaz(Request $zahtjev): Response
    {
        $radnik = $this->auth()->zahtijevajUlogu(Auth::RADNIK, Auth::ADMIN);

        return Response::podaci(Prikaz::parkiranje($this->app->parkiranjaServis()->ulaz($radnik, $zahtjev->json())), 201);
    }

    /** @param array{id: int} $p */
    public function izlaz(Request $zahtjev, array $p): Response
    {
        $this->auth()->zahtijevajUlogu(Auth::RADNIK, Auth::ADMIN);

        return Response::podaci(Prikaz::parkiranje($this->app->parkiranjaServis()->izlaz($p['id'])));
    }
}
