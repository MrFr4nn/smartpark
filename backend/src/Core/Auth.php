<?php

declare(strict_types=1);

namespace SmartPark\Core;

use SmartPark\Repositories\KorisnikRepository;

/**
 * Prijavljeni korisnik. Korisnik se pri svakom zahtjevu ponovno učitava iz baze,
 * pa deaktivacija, promjena uloge i promjena lozinke odmah vrijede i za otvorene sesije.
 */
final class Auth
{
    public const KORISNIK = 'korisnik';
    public const RADNIK = 'radnik';
    public const ADMIN = 'administrator';

    /** @var array<string, mixed>|null */
    private ?array $korisnik = null;
    private bool $ucitano = false;
    private bool $deaktiviran = false;

    public function __construct(private readonly KorisnikRepository $korisnici)
    {
    }

    /** @return array<string, mixed>|null */
    public function korisnik(): ?array
    {
        if (!$this->ucitano) {
            $this->ucitano = true;
            $this->korisnik = $this->ucitaj();
        }

        return $this->korisnik;
    }

    /** @return array<string, mixed> */
    public function zahtijevajPrijavu(): array
    {
        $korisnik = $this->korisnik();
        if ($korisnik === null) {
            if ($this->deaktiviran) {
                throw new HttpException(403, 'RACUN_DEAKTIVIRAN', 'Vaš račun je deaktiviran. Obratite se administratoru.');
            }
            throw HttpException::nijePrijavljen();
        }

        return $korisnik;
    }

    /** @return array<string, mixed> */
    public function zahtijevajUlogu(string ...$uloge): array
    {
        $korisnik = $this->zahtijevajPrijavu();
        if (!in_array($korisnik['uloga'], $uloge, true)) {
            throw HttpException::zabranjeno();
        }

        return $korisnik;
    }

    public function je(string ...$uloge): bool
    {
        $korisnik = $this->korisnik();

        return $korisnik !== null && in_array($korisnik['uloga'], $uloge, true);
    }

    /** @param array<string, mixed> $korisnik redak iz baze */
    public function prijavi(array $korisnik): void
    {
        Session::obnovi(); // zaštita od fiksacije sesije
        $_SESSION['korisnik_id'] = (int) $korisnik['id'];
        $_SESSION['otisak'] = self::otisak((string) $korisnik['lozinka_hash']);
        $this->korisnik = $korisnik;
        $this->ucitano = true;
    }

    /** Nakon promjene lozinke: ova sesija ostaje valjana, ostale otvorene sesije prestaju vrijediti. */
    public function osvjeziOtisak(string $noviHash): void
    {
        $_SESSION['otisak'] = self::otisak($noviHash);
    }

    private static function otisak(string $hash): string
    {
        return hash('sha256', $hash);
    }

    /** @return array<string, mixed>|null */
    private function ucitaj(): ?array
    {
        $id = $_SESSION['korisnik_id'] ?? null;
        if (!is_int($id)) {
            return null;
        }

        $korisnik = $this->korisnici->nadji($id);
        $otisak = $_SESSION['otisak'] ?? '';
        $valjan = $korisnik !== null
            && is_string($otisak)
            && hash_equals(self::otisak((string) $korisnik['lozinka_hash']), $otisak);

        if (!$valjan || !(bool) $korisnik['aktivan']) {
            $this->deaktiviran = $valjan; // valjana sesija, ali račun je deaktiviran
            unset($_SESSION['korisnik_id'], $_SESSION['otisak']);
            Session::obnovi();

            return null;
        }

        return $korisnik;
    }
}
