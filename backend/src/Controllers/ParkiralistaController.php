<?php

declare(strict_types=1);

namespace SmartPark\Controllers;

use SmartPark\Core\Auth;
use SmartPark\Core\HttpException;
use SmartPark\Core\Paginacija;
use SmartPark\Core\Request;
use SmartPark\Core\Response;
use SmartPark\Core\Validator;
use SmartPark\Core\Vrijeme;
use SmartPark\Prikaz\Prikaz;
use SmartPark\Services\ParkiralistaServis;
use SmartPark\Services\PrognozaServis;

final class ParkiralistaController extends Kontroler
{
    private function servis(): ParkiralistaServis
    {
        return $this->app->parkiralistaServis();
    }

    private function jeAdmin(): bool
    {
        return $this->auth()->je(Auth::ADMIN);
    }

    // ---- javno ----

    public function popis(Request $zahtjev): Response
    {
        $paginacija = Paginacija::izZahtjeva($zahtjev);
        [$redovi, $ukupno] = $this->servis()->popis($zahtjev, $this->jeAdmin(), $paginacija->poStranici, $paginacija->offset());

        return Response::popis(array_map([Prikaz::class, 'parkiraliste'], $redovi), $paginacija->meta($ukupno));
    }

    public function gradovi(Request $zahtjev): Response
    {
        return Response::podaci($this->app->parkiralistaRepo()->gradovi());
    }

    /** @param array{id: int} $p */
    public function detalji(Request $zahtjev, array $p): Response
    {
        $parkiraliste = $this->servis()->dohvati($p['id'], $this->jeAdmin());
        $mjesta = $this->app->parkiralistaRepo()->mjesta($p['id'], false);

        return Response::podaci(Prikaz::parkiraliste($parkiraliste) + [
            'po_tipu'     => ParkiralistaServis::poTipu($mjesta),
            'geokodirano' => Vrijeme::iso($parkiraliste['geokodirano']),
        ]);
    }

    /** @param array{id: int} $p */
    public function mjesta(Request $zahtjev, array $p): Response
    {
        $admin = $this->jeAdmin();
        $this->servis()->dohvati($p['id'], $admin);

        return Response::podaci(array_map(
            [Prikaz::class, 'mjesto'],
            $this->app->parkiralistaRepo()->mjesta($p['id'], $admin),
        ));
    }

    /** @param array{id: int} $p */
    public function dostupnost(Request $zahtjev, array $p): Response
    {
        $parkiraliste = $this->servis()->dohvati($p['id'], $this->jeAdmin());
        $v = new Validator($zahtjev->query, true);
        $od = $v->datumVrijeme('od', false);
        $do = $v->datumVrijeme('do', false);
        $tip = $v->izbor('tip', ParkiralistaServis::TIPOVI, false);
        $v->provjeri();
        if (($od === null) !== ($do === null)) {
            throw HttpException::validacija([($od === null ? 'od' : 'do') => 'Pošaljite oba parametra (od i do) ili nijedan.']);
        }
        if ($od !== null && $do <= $od) {
            throw HttpException::validacija(['do' => 'Kraj termina mora biti nakon početka.']);
        }
        if ($od !== null && $do->getTimestamp() - $od->getTimestamp() > 7 * 86400) {
            throw HttpException::validacija(['do' => 'Termin smije trajati najviše 7 dana.']);
        }

        return Response::podaci($this->servis()->dostupnost($parkiraliste, $od, $do, $tip));
    }

    /** @param array{id: int} $p */
    public function cjenici(Request $zahtjev, array $p): Response
    {
        $this->servis()->dohvati($p['id'], $this->jeAdmin());

        return Response::podaci(array_map([Prikaz::class, 'cjenik'], $this->app->parkiralistaRepo()->cjenici($p['id'])));
    }

    /** @param array{id: int} $p */
    public function vrijeme(Request $zahtjev, array $p): Response
    {
        $parkiraliste = $this->servis()->dohvati($p['id'], $this->jeAdmin());
        if ($parkiraliste['geografska_sirina'] === null || $parkiraliste['geografska_duzina'] === null) {
            throw HttpException::nijePronadeno('Parkiralište nema koordinate, pa prognoza nije dostupna.');
        }

        // simulacija kvara samo za demonstraciju: administrator + uključen demo način
        $simulacija = null;
        $trazena = $zahtjev->parametar('simuliraj');
        if ($trazena !== null) {
            $this->auth()->zahtijevajUlogu(Auth::ADMIN);
            if (!(bool) $this->app->config()->get('app.demo', false)) {
                throw HttpException::zabranjeno('Simulacija kvara dostupna je samo u demo načinu.');
            }
            $v = new Validator(['simuliraj' => $trazena], true);
            $simulacija = $v->izbor('simuliraj', PrognozaServis::SIMULACIJE);
            $v->provjeri();
        }

        return Response::podaci($this->app->prognoza()->prognoza($parkiraliste, $simulacija));
    }

    // ---- administracija ----

    public function stvori(Request $zahtjev): Response
    {
        $admin = $this->auth()->zahtijevajUlogu(Auth::ADMIN);
        [$p, $geo] = $this->servis()->stvori($admin, $zahtjev->json());

        return Response::podaci(Prikaz::parkiraliste($p), 201, ['geokodiranje' => $geo]);
    }

    /** @param array{id: int} $p */
    public function uredi(Request $zahtjev, array $p): Response
    {
        $admin = $this->auth()->zahtijevajUlogu(Auth::ADMIN);
        [$parkiraliste, $geo] = $this->servis()->uredi($admin, $p['id'], $zahtjev->json());

        return Response::podaci(Prikaz::parkiraliste($parkiraliste), 200, ['geokodiranje' => $geo]);
    }

    /** @param array{id: int} $p */
    public function obrisi(Request $zahtjev, array $p): Response
    {
        $admin = $this->auth()->zahtijevajUlogu(Auth::ADMIN);
        $this->servis()->deaktiviraj($admin, $p['id']);

        return Response::bezSadrzaja();
    }

    /** @param array{id: int} $p */
    public function geokodiraj(Request $zahtjev, array $p): Response
    {
        $admin = $this->auth()->zahtijevajUlogu(Auth::ADMIN);
        [$parkiraliste, $geo] = $this->servis()->geokodiraj($admin, $p['id']);

        return Response::podaci(Prikaz::parkiraliste($parkiraliste), 200, ['geokodiranje' => $geo]);
    }

    /** @param array{id: int} $p */
    public function dodajMjesto(Request $zahtjev, array $p): Response
    {
        $admin = $this->auth()->zahtijevajUlogu(Auth::ADMIN);

        return Response::podaci(Prikaz::mjesto($this->servis()->dodajMjesto($admin, $p['id'], $zahtjev->json())), 201);
    }

    /** @param array{id: int} $p */
    public function urediMjesto(Request $zahtjev, array $p): Response
    {
        $admin = $this->auth()->zahtijevajUlogu(Auth::ADMIN);

        return Response::podaci(Prikaz::mjesto($this->servis()->urediMjesto($admin, $p['id'], $zahtjev->json())));
    }

    /** @param array{id: int} $p */
    public function dodajCjenik(Request $zahtjev, array $p): Response
    {
        $admin = $this->auth()->zahtijevajUlogu(Auth::ADMIN);

        return Response::podaci(Prikaz::cjenik($this->servis()->dodajCjenik($admin, $p['id'], $zahtjev->json())), 201);
    }
}
