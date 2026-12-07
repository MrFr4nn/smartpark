<?php

declare(strict_types=1);

namespace SmartPark\Services;

use PDOException;
use SmartPark\Core\Auth;
use SmartPark\Core\Csrf;
use SmartPark\Core\Database;
use SmartPark\Core\HttpException;
use SmartPark\Core\Session;
use SmartPark\Core\Validator;
use SmartPark\Repositories\KorisnikRepository;

/** Registracija, prijava, odjava, profil i promjena lozinke. */
final class AuthServis
{
    // hash nepostojeće lozinke: provjera traje jednako dugo i kad e-mail ne postoji
    private const LAZNI_HASH = '$2y$10$C.esTMaUlEY8mxUgVq2Y2.0VYgpEiMzOIOs70DAV6hUcQcZ58Cz.6';

    public function __construct(
        private readonly KorisnikRepository $korisnici,
        private readonly Auth $auth,
        private readonly PrijavaLimiter $limiter,
        private readonly JsonSchemaProvjera $schema,
    ) {
    }

    /**
     * @param array<string, mixed> $podaci
     * @return array<string, mixed> novi korisnik
     */
    public function registriraj(array $podaci): array
    {
        $this->schema->provjeri('registracija', $podaci);

        $v = new Validator($podaci);
        $ime = $v->tekst('ime', 1, 60);
        $prezime = $v->tekst('prezime', 1, 60);
        $email = $v->email('email');
        $lozinka = $v->lozinka('lozinka');
        $v->provjeri();
        // polje "uloga" (ako je poslano) namjerno se zanemaruje: registracija uvijek daje ulogu korisnik

        if ($this->korisnici->postojiEmail($email)) {
            throw HttpException::sukob('EMAIL_ZAUZET', 'Račun s tom e-mail adresom već postoji.');
        }

        try {
            $id = $this->korisnici->stvori($ime, $prezime, $email, password_hash($lozinka, PASSWORD_DEFAULT));
        } catch (PDOException $e) {
            if (Database::jeDuplikat($e)) {
                throw HttpException::sukob('EMAIL_ZAUZET', 'Račun s tom e-mail adresom već postoji.');
            }
            throw $e;
        }

        return $this->korisnici->nadji($id);
    }

    /**
     * @param array<string, mixed> $podaci
     * @return array{korisnik: array<string, mixed>, csrf_token: string}
     */
    public function prijavi(array $podaci): array
    {
        $v = new Validator($podaci);
        $email = $v->tekst('email', 1, 190);
        $lozinka = $v->lozinka('lozinka', false);
        $v->provjeri();
        $email = mb_strtolower($email);

        $cekaj = $this->limiter->blokiranoJos($email);
        if ($cekaj > 0) {
            throw new HttpException(429, 'PREVISE_POKUSAJA', sprintf(
                'Previše neuspjelih pokušaja prijave. Pokušajte ponovno za %d min.',
                (int) ceil($cekaj / 60),
            ), [], ['Retry-After' => (string) $cekaj]);
        }

        $korisnik = $this->korisnici->nadjiPoEmailu($email);
        $ispravno = password_verify($lozinka, $korisnik['lozinka_hash'] ?? self::LAZNI_HASH);
        if ($korisnik === null || !$ispravno) {
            $this->limiter->zabiljeziNeuspjeh($email);
            throw new HttpException(401, 'POGRESNI_PODACI', 'Pogrešan e-mail ili lozinka.');
        }
        if (!(bool) $korisnik['aktivan']) {
            throw new HttpException(403, 'RACUN_DEAKTIVIRAN', 'Vaš račun je deaktiviran. Obratite se administratoru.');
        }

        if (password_needs_rehash($korisnik['lozinka_hash'], PASSWORD_DEFAULT)) {
            $korisnik['lozinka_hash'] = password_hash($lozinka, PASSWORD_DEFAULT);
            $this->korisnici->postaviLozinku((int) $korisnik['id'], $korisnik['lozinka_hash']);
        }

        $this->limiter->ocisti($email);
        $this->auth->prijavi($korisnik); // novi ID sesije

        return ['korisnik' => $korisnik, 'csrf_token' => Csrf::obnovi()];
    }

    public function odjavi(): void
    {
        $this->auth->zahtijevajPrijavu();
        Session::unisti();
    }

    /**
     * @param array<string, mixed> $korisnik
     * @param array<string, mixed> $podaci
     * @return array<string, mixed>
     */
    public function urediProfil(array $korisnik, array $podaci): array
    {
        $v = new Validator($podaci);
        $v->zabrani(['uloga', 'uloga_id', 'aktivan', 'email', 'lozinka', 'id'], 'Ovo polje se ne može mijenjati kroz profil.');
        $v->samoPolja(['ime', 'prezime', 'uloga', 'uloga_id', 'aktivan', 'email', 'lozinka', 'id']);
        $polja = [];
        if ($v->ima('ime')) {
            $polja['ime'] = $v->tekst('ime', 1, 60);
        }
        if ($v->ima('prezime')) {
            $polja['prezime'] = $v->tekst('prezime', 1, 60);
        }
        if ($polja === [] && !$v->imaGresaka()) {
            $v->dodajGresku('ime', 'Pošaljite barem jedno polje (ime ili prezime).');
        }
        $v->provjeri();

        $this->korisnici->azurirajProfil((int) $korisnik['id'], $polja);

        return $this->korisnici->nadji((int) $korisnik['id']);
    }

    /**
     * @param array<string, mixed> $korisnik
     * @param array<string, mixed> $podaci
     */
    public function promijeniLozinku(array $korisnik, array $podaci): void
    {
        $v = new Validator($podaci);
        $trenutna = $v->lozinka('trenutna_lozinka', false);
        $nova = $v->lozinka('nova_lozinka');
        $v->provjeri();

        if (!password_verify($trenutna, $korisnik['lozinka_hash'])) {
            throw HttpException::validacija(['trenutna_lozinka' => 'Trenutna lozinka nije ispravna.']);
        }
        if ($trenutna === $nova) {
            throw HttpException::validacija(['nova_lozinka' => 'Nova lozinka mora biti različita od trenutne.']);
        }

        $hash = password_hash($nova, PASSWORD_DEFAULT);
        $this->korisnici->postaviLozinku((int) $korisnik['id'], $hash);
        Session::obnovi();
        $this->auth->osvjeziOtisak($hash); // ostale otvorene sesije tog korisnika prestaju vrijediti
        Csrf::obnovi();
    }
}
