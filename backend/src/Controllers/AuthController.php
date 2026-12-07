<?php

declare(strict_types=1);

namespace SmartPark\Controllers;

use SmartPark\Core\Csrf;
use SmartPark\Core\Request;
use SmartPark\Core\Response;
use SmartPark\Prikaz\Prikaz;

final class AuthController extends Kontroler
{
    public function csrf(Request $zahtjev): Response
    {
        return Response::podaci(['csrf_token' => Csrf::token()]);
    }

    public function registracija(Request $zahtjev): Response
    {
        $korisnik = $this->app->authServis()->registriraj($zahtjev->json());

        return Response::podaci(Prikaz::korisnik($korisnik), 201);
    }

    public function prijava(Request $zahtjev): Response
    {
        $rezultat = $this->app->authServis()->prijavi($zahtjev->json());

        return Response::podaci([
            'korisnik'   => Prikaz::korisnik($rezultat['korisnik']),
            'csrf_token' => $rezultat['csrf_token'],
        ]);
    }

    public function odjava(Request $zahtjev): Response
    {
        $this->app->authServis()->odjavi();

        return Response::bezSadrzaja();
    }

    public function ja(Request $zahtjev): Response
    {
        return Response::podaci(Prikaz::korisnik($this->auth()->zahtijevajPrijavu()));
    }

    public function urediProfil(Request $zahtjev): Response
    {
        $korisnik = $this->auth()->zahtijevajPrijavu();

        return Response::podaci(Prikaz::korisnik($this->app->authServis()->urediProfil($korisnik, $zahtjev->json())));
    }

    public function promijeniLozinku(Request $zahtjev): Response
    {
        $korisnik = $this->auth()->zahtijevajPrijavu();
        $this->app->authServis()->promijeniLozinku($korisnik, $zahtjev->json());

        return Response::bezSadrzaja();
    }
}
