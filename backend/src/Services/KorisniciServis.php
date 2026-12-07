<?php

declare(strict_types=1);

namespace SmartPark\Services;

use SmartPark\Core\Auth;
use SmartPark\Core\HttpException;
use SmartPark\Core\Validator;
use SmartPark\Repositories\KorisnikRepository;

/** Administracija korisnika: uloge, aktivacija i deaktivacija. */
final class KorisniciServis
{
    public const ULOGE = [Auth::KORISNIK, Auth::RADNIK, Auth::ADMIN];

    public function __construct(
        private readonly KorisnikRepository $korisnici,
        private readonly Dnevnik $dnevnik,
    ) {
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $podaci
     * @return array<string, mixed>
     */
    public function uredi(array $admin, int $id, array $podaci): array
    {
        $korisnik = $this->korisnici->nadji($id);
        if ($korisnik === null) {
            throw HttpException::nijePronadeno('Korisnik ne postoji.');
        }

        $v = new Validator($podaci);
        $v->samoPolja(['uloga', 'aktivan']);
        $uloga = $v->ima('uloga') ? $v->izbor('uloga', self::ULOGE) : null;
        $aktivan = $v->ima('aktivan') ? $v->logicki('aktivan') : null;
        if (!$v->ima('uloga') && !$v->ima('aktivan')) {
            $v->dodajGresku('uloga', 'Pošaljite ulogu i/ili aktivnost.');
        }
        $v->provjeri();

        $sebe = (int) $admin['id'] === $id;
        if ($sebe && $aktivan === false) {
            throw HttpException::zabranjeno('Ne možete deaktivirati vlastiti račun.');
        }
        if ($sebe && $uloga !== null && $uloga !== Auth::ADMIN) {
            throw HttpException::zabranjeno('Ne možete sebi oduzeti ulogu administratora.');
        }

        if ($uloga !== null && $uloga !== $korisnik['uloga']) {
            $this->korisnici->postaviUlogu($id, $uloga);
            $this->dnevnik->zapisi($admin, 'promjena_uloge', 'korisnik', $id);
        }
        if ($aktivan !== null && $aktivan !== (bool) $korisnik['aktivan']) {
            // Auth pri svakom zahtjevu provjerava "aktivan", pa deaktivacija odmah vrijedi i za otvorene sesije
            $this->korisnici->postaviAktivan($id, $aktivan);
            $this->dnevnik->zapisi($admin, $aktivan ? 'aktivacija' : 'deaktivacija', 'korisnik', $id);
        }

        return $this->korisnici->nadji($id);
    }
}
