<?php

declare(strict_types=1);

namespace SmartPark\Repositories;

use SmartPark\Core\Database;
use SmartPark\Core\Uvjeti;

final class KorisnikRepository
{
    private const SELECT = 'SELECT k.id, k.ime, k.prezime, k.email, k.lozinka_hash, k.aktivan, k.stvoreno, k.azurirano,
                                   k.uloga_id, u.naziv AS uloga
                            FROM korisnici k
                            JOIN uloge u ON u.id = k.uloga_id';

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function nadji(int $id): ?array
    {
        return $this->db->jedan(self::SELECT . ' WHERE k.id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function nadjiPoEmailu(string $email): ?array
    {
        return $this->db->jedan(self::SELECT . ' WHERE k.email = :email', ['email' => $email]);
    }

    public function postojiEmail(string $email): bool
    {
        return $this->db->vrijednost('SELECT 1 FROM korisnici WHERE email = :email', ['email' => $email]) !== null;
    }

    /** Registracija: uloga je uvijek "korisnik". */
    public function stvori(string $ime, string $prezime, string $email, string $hash): int
    {
        return $this->db->umetni(
            "INSERT INTO korisnici (uloga_id, ime, prezime, email, lozinka_hash)
             SELECT u.id, :ime, :prezime, :email, :hash FROM uloge u WHERE u.naziv = 'korisnik'",
            ['ime' => $ime, 'prezime' => $prezime, 'email' => $email, 'hash' => $hash],
        );
    }

    /** @param array{ime?: string, prezime?: string} $polja */
    public function azurirajProfil(int $id, array $polja): void
    {
        $set = [];
        $parametri = ['id' => $id];
        foreach (['ime', 'prezime'] as $polje) {
            if (array_key_exists($polje, $polja)) {
                $set[] = "$polje = :$polje";
                $parametri[$polje] = $polja[$polje];
            }
        }
        if ($set !== []) {
            $this->db->izvrsi('UPDATE korisnici SET ' . implode(', ', $set) . ' WHERE id = :id', $parametri);
        }
    }

    public function postaviLozinku(int $id, string $hash): void
    {
        $this->db->izvrsi('UPDATE korisnici SET lozinka_hash = :hash WHERE id = :id', ['hash' => $hash, 'id' => $id]);
    }

    public function postaviUlogu(int $id, string $uloga): void
    {
        $this->db->izvrsi(
            'UPDATE korisnici SET uloga_id = (SELECT u.id FROM uloge u WHERE u.naziv = :uloga) WHERE id = :id',
            ['uloga' => $uloga, 'id' => $id],
        );
    }

    public function postaviAktivan(int $id, bool $aktivan): void
    {
        $this->db->izvrsi('UPDATE korisnici SET aktivan = :aktivan WHERE id = :id', ['aktivan' => $aktivan, 'id' => $id]);
    }

    /**
     * @param array{pretraga?: ?string, uloga?: ?string, aktivan?: ?bool} $filtri
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function popis(array $filtri, int $limit, int $offset): array
    {
        $u = new Uvjeti();
        if (!empty($filtri['pretraga'])) {
            $q = Uvjeti::like($filtri['pretraga']);
            $u->dodaj("k.ime LIKE ? OR k.prezime LIKE ? OR k.email LIKE ? OR CONCAT(k.ime, ' ', k.prezime) LIKE ?", $q, $q, $q, $q);
        }
        if (!empty($filtri['uloga'])) {
            $u->dodaj('u.naziv = ?', $filtri['uloga']);
        }
        if (isset($filtri['aktivan'])) {
            $u->dodaj('k.aktivan = ?', $filtri['aktivan']);
        }

        $ukupno = (int) $this->db->vrijednost(
            'SELECT COUNT(*) FROM korisnici k JOIN uloge u ON u.id = k.uloga_id WHERE ' . $u->sql(),
            $u->parametri(),
        );
        $redovi = $this->db->svi(
            self::SELECT . ' WHERE ' . $u->sql() . ' ORDER BY k.prezime, k.ime, k.id LIMIT :limit OFFSET :offset',
            $u->parametri() + ['limit' => $limit, 'offset' => $offset],
        );

        return [$redovi, $ukupno];
    }

    /** @return list<array<string, mixed>> */
    public function uloge(): array
    {
        return $this->db->svi('SELECT id, naziv FROM uloge ORDER BY id');
    }

    /** @return array{broj_rezervacija: int, broj_parkiranja: int} */
    public function brojevi(int $id): array
    {
        return [
            'broj_rezervacija' => (int) $this->db->vrijednost('SELECT COUNT(*) FROM rezervacije WHERE korisnik_id = :id', ['id' => $id]),
            'broj_parkiranja'  => (int) $this->db->vrijednost('SELECT COUNT(*) FROM parkiranja WHERE korisnik_id = :id', ['id' => $id]),
        ];
    }
}
