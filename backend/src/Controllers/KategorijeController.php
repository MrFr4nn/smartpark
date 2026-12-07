<?php

declare(strict_types=1);

namespace SmartPark\Controllers;

use SmartPark\Core\Auth;
use SmartPark\Core\Request;
use SmartPark\Core\Response;
use SmartPark\Prikaz\Prikaz;

final class KategorijeController extends Kontroler
{
    public function popis(Request $zahtjev): Response
    {
        $admin = $this->auth()->je(Auth::ADMIN);

        return Response::podaci(array_map(
            static fn (array $k) => Prikaz::kategorija($k, $admin),
            $this->app->kategorijeRepo()->svi(),
        ));
    }

    public function stvori(Request $zahtjev): Response
    {
        $admin = $this->auth()->zahtijevajUlogu(Auth::ADMIN);

        return Response::podaci(Prikaz::kategorija($this->app->kategorijeServis()->stvori($admin, $zahtjev->json()), true), 201);
    }

    /** @param array{id: int} $p */
    public function uredi(Request $zahtjev, array $p): Response
    {
        $admin = $this->auth()->zahtijevajUlogu(Auth::ADMIN);

        return Response::podaci(Prikaz::kategorija($this->app->kategorijeServis()->uredi($admin, $p['id'], $zahtjev->json()), true));
    }

    /** @param array{id: int} $p */
    public function obrisi(Request $zahtjev, array $p): Response
    {
        $admin = $this->auth()->zahtijevajUlogu(Auth::ADMIN);
        $this->app->kategorijeServis()->obrisi($admin, $p['id']);

        return Response::bezSadrzaja();
    }
}
