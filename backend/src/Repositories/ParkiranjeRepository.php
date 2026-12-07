<?php

declare(strict_types=1);

namespace SmartPark\Repositories;

use DateTimeImmutable;
use SmartPark\Core\Database;
use SmartPark\Core\Uvjeti;
use SmartPark\Core\Vrijeme;

final class ParkiranjeRepository
{
    private const SELECT = 'SELECT pk.id, pk.rezervacija_id, pk.korisnik_id, pk.mjesto_id, pk.registracija, pk.ulaz, pk.izlaz,
                                   pk.cijena_po_satu, pk.dnevni_maksimum, pk.iznos, pk.evidentirao_id,
                                   k.ime AS korisnik_ime, k.prezime AS korisnik_prezime,
                                   e.ime AS evidentirao_ime, e.prezime AS evidentirao_prezime,
                                   m.oznaka AS mjesto_oznaka, p.id AS parkiraliste_id, p.naziv AS parkiraliste_naziv
                            FROM parkiranja pk
                            JOIN parkirna_mjesta m ON m.id = pk.mjesto_id
                            JOIN parkiralista p ON p.id = m.parkiraliste_id
                            LEFT JOIN korisnici k ON k.id = pk.korisnik_id
                            LEFT JOIN korisnici e ON e.id = pk.evidentirao_id';

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array{korisnik_id?: ?int, stanje?: ?string, parkiraliste_id?: ?int, od?: ?DateTimeImmutable, do?: ?DateTimeImmutable, registracija?: ?string} $f
     */
    private function uvjeti(array $f): Uvjeti
    {
        $u = new Uvjeti();
        if (!empty($f['korisnik_id'])) {
            $u->dodaj('pk.korisnik_id = ?', $f['korisnik_id']);
        }
        if (($f['stanje'] ?? null) === 'aktivno') {
            $u->dodaj('pk.izlaz IS NULL');
        } elseif (($f['stanje'] ?? null) === 'zavrseno') {
            $u->dodaj('pk.izlaz IS NOT NULL');
        }
        if (!empty($f['parkiraliste_id'])) {
            $u->dodaj('p.id = ?', $f['parkiraliste_id']);
        }
        if (!empty($f['od'])) {
            $u->dodaj('pk.ulaz >= ?', Vrijeme::zaBazu($f['od']));
        }
        if (!empty($f['do'])) {
            $u->dodaj('pk.ulaz < ?', Vrijeme::zaBazu($f['do']->modify('+1 day')));
        }
        if (!empty($f['registracija'])) {
            $u->dodaj('pk.registracija LIKE ?', Uvjeti::like($f['registracija']));
        }

        return $u;
    }

    /**
     * @param array<string, mixed> $f
     * @return array{0: list<array<string, mixed>>, 1: int, 2: float}
     */
    public function popis(array $f, int $limit, int $offset): array
    {
        $u = $this->uvjeti($f);
        $iz = ' FROM parkiranja pk
                JOIN parkirna_mjesta m ON m.id = pk.mjesto_id
                JOIN parkiralista p ON p.id = m.parkiraliste_id
                WHERE ' . $u->sql();
        $zbroj = $this->db->jedan('SELECT COUNT(*) AS ukupno, COALESCE(SUM(pk.iznos), 0) AS iznos' . $iz, $u->parametri());
        $redovi = $this->db->svi(
            self::SELECT . ' WHERE ' . $u->sql() . ' ORDER BY pk.ulaz DESC, pk.id DESC LIMIT :limit OFFSET :offset',
            $u->parametri() + ['limit' => $limit, 'offset' => $offset],
        );

        return [$redovi, (int) $zbroj['ukupno'], round((float) $zbroj['iznos'], 2)];
    }

    /** @return array<string, mixed>|null */
    public function nadji(int $id): ?array
    {
        return $this->db->jedan(self::SELECT . ' WHERE pk.id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function zakljucaj(int $id): ?array
    {
        return $this->db->jedan(
            'SELECT id, ulaz, izlaz, cijena_po_satu, dnevni_maksimum FROM parkiranja WHERE id = :id FOR UPDATE',
            ['id' => $id],
        );
    }

    public function mjestoZauzeto(int $mjestoId): bool
    {
        return $this->db->vrijednost(
            'SELECT 1 FROM parkiranja WHERE mjesto_id = :m AND izlaz IS NULL FOR UPDATE',
            ['m' => $mjestoId],
        ) !== null;
    }

    public function voziloNaParkiralistu(string $registracija): bool
    {
        return $this->db->vrijednost(
            'SELECT 1 FROM parkiranja WHERE registracija = :r AND izlaz IS NULL LIMIT 1',
            ['r' => $registracija],
        ) !== null;
    }

    /** @param array<string, mixed> $p */
    public function stvori(array $p): int
    {
        return $this->db->umetni(
            'INSERT INTO parkiranja (rezervacija_id, korisnik_id, mjesto_id, registracija, ulaz, cijena_po_satu, dnevni_maksimum, evidentirao_id)
             VALUES (:rez, :kor, :mjesto, :reg, :ulaz, :cijena, :max, :evid)',
            [
                'rez'    => $p['rezervacija_id'],
                'kor'    => $p['korisnik_id'],
                'mjesto' => $p['mjesto_id'],
                'reg'    => $p['registracija'],
                'ulaz'   => Vrijeme::zaBazu($p['ulaz']),
                'cijena' => $p['cijena_po_satu'],
                'max'    => $p['dnevni_maksimum'],
                'evid'   => $p['evidentirao_id'],
            ],
        );
    }

    public function zabiljeziIzlaz(int $id, DateTimeImmutable $izlaz, float $iznos): void
    {
        $this->db->izvrsi(
            'UPDATE parkiranja SET izlaz = :izlaz, iznos = :iznos WHERE id = :id AND izlaz IS NULL',
            ['izlaz' => Vrijeme::zaBazu($izlaz), 'iznos' => number_format($iznos, 2, '.', ''), 'id' => $id],
        );
    }

    /** @return array{ukupno: float, broj_parkiranja: int, po_mjesecima: list<array<string, mixed>>} */
    public function troskovi(int $korisnikId): array
    {
        $redovi = $this->db->svi(
            "SELECT DATE_FORMAT(ulaz, '%Y-%m') AS mjesec, COUNT(*) AS broj, SUM(iznos) AS iznos
             FROM parkiranja WHERE korisnik_id = :k AND izlaz IS NOT NULL
             GROUP BY mjesec ORDER BY mjesec DESC",
            ['k' => $korisnikId],
        );
        $poMjesecima = array_map(static fn (array $r): array => [
            'mjesec'          => $r['mjesec'],
            'broj_parkiranja' => (int) $r['broj'],
            'iznos'           => round((float) $r['iznos'], 2),
        ], $redovi);

        return [
            'ukupno'          => round(array_sum(array_column($poMjesecima, 'iznos')), 2),
            'broj_parkiranja' => array_sum(array_column($poMjesecima, 'broj_parkiranja')),
            'po_mjesecima'    => $poMjesecima,
        ];
    }
}
