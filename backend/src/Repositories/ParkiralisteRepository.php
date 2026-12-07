<?php

declare(strict_types=1);

namespace SmartPark\Repositories;

use DateTimeImmutable;
use SmartPark\Core\Database;
use SmartPark\Core\Uvjeti;
use SmartPark\Core\Vrijeme;

/**
 * Parkirališta, parkirna mjesta i cjenici.
 * Dostupnost je simulacija iz podataka u bazi: mjesto je zauzeto ako na njemu postoji
 * parkiranje bez izlaza, a rezervirano ako je aktivna rezervacija upravo u tijeku.
 */
final class ParkiralisteRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Osnovni upit s izračunatim brojem mjesta, slobodnih mjesta i važećim cjenikom.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function osnovniUpit(): array
    {
        $sada = Vrijeme::zaBazu(Vrijeme::sada());
        $sql = "SELECT p.id, p.naziv, p.adresa, p.grad, p.geografska_sirina, p.geografska_duzina,
                       p.geokodirano, p.geokod_adresa, p.radi_od, p.radi_do, p.aktivno,
                       (SELECT COUNT(*) FROM parkirna_mjesta m
                         WHERE m.parkiraliste_id = p.id AND m.aktivno = 1) AS broj_mjesta,
                       (SELECT COUNT(*) FROM parkirna_mjesta m
                         WHERE m.parkiraliste_id = p.id AND m.aktivno = 1
                           AND NOT EXISTS (SELECT 1 FROM parkiranja pk WHERE pk.mjesto_id = m.id AND pk.izlaz IS NULL)
                           AND NOT EXISTS (SELECT 1 FROM rezervacije r WHERE r.mjesto_id = m.id AND r.status = 'aktivna'
                                             AND r.pocetak <= :s1 AND r.kraj > :s2)) AS slobodno_mjesta,
                       (SELECT c.cijena_po_satu FROM cjenici c
                         WHERE c.parkiraliste_id = p.id AND c.vrijedi_od <= :s3 AND (c.vrijedi_do IS NULL OR c.vrijedi_do > :s4)
                         ORDER BY c.vrijedi_od DESC LIMIT 1) AS cijena_po_satu,
                       (SELECT c.dnevni_maksimum FROM cjenici c
                         WHERE c.parkiraliste_id = p.id AND c.vrijedi_od <= :s5 AND (c.vrijedi_do IS NULL OR c.vrijedi_do > :s6)
                         ORDER BY c.vrijedi_od DESC LIMIT 1) AS dnevni_maksimum
                FROM parkiralista p";

        return [$sql, ['s1' => $sada, 's2' => $sada, 's3' => $sada, 's4' => $sada, 's5' => $sada, 's6' => $sada]];
    }

    /**
     * @param array{pretraga?: ?string, grad?: ?string, tip?: ?string, otvoreno?: bool, slobodno?: bool, sva?: bool} $f
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function popis(array $f, int $limit, int $offset): array
    {
        [$osnova, $parametri] = $this->osnovniUpit();
        $u = new Uvjeti();
        if (empty($f['sva'])) {
            $u->dodaj('x.aktivno = 1');
        }
        if (!empty($f['pretraga'])) {
            $q = Uvjeti::like($f['pretraga']);
            $u->dodaj('x.naziv LIKE ? OR x.adresa LIKE ?', $q, $q);
        }
        if (!empty($f['grad'])) {
            $u->dodaj('x.grad = ?', $f['grad']);
        }
        if (!empty($f['tip'])) {
            $u->dodaj('EXISTS (SELECT 1 FROM parkirna_mjesta m WHERE m.parkiraliste_id = x.id AND m.aktivno = 1 AND m.tip = ?)', $f['tip']);
        }
        if (!empty($f['otvoreno'])) {
            $vrijeme = Vrijeme::sada()->format('H:i:s');
            $u->dodaj('x.radi_od <= ? AND x.radi_do > ?', $vrijeme, $vrijeme);
        }
        if (!empty($f['slobodno'])) {
            $u->dodaj('x.slobodno_mjesta > 0');
        }

        $iz = '(' . $osnova . ') x WHERE ' . $u->sql();
        $sviParametri = $parametri + $u->parametri();
        $ukupno = (int) $this->db->vrijednost('SELECT COUNT(*) FROM ' . $iz, $sviParametri);
        $redovi = $this->db->svi(
            'SELECT * FROM ' . $iz . ' ORDER BY x.grad, x.naziv, x.id LIMIT :limit OFFSET :offset',
            $sviParametri + ['limit' => $limit, 'offset' => $offset],
        );

        return [$redovi, $ukupno];
    }

    /** @return array<string, mixed>|null */
    public function nadji(int $id): ?array
    {
        [$osnova, $parametri] = $this->osnovniUpit();

        return $this->db->jedan($osnova . ' WHERE p.id = :id', $parametri + ['id' => $id]);
    }

    public function postoji(int $id): bool
    {
        return $this->db->vrijednost('SELECT 1 FROM parkiralista WHERE id = :id', ['id' => $id]) !== null;
    }

    /** Osnovni podaci parkirališta uz zaključavanje retka (unutar transakcije). */
    public function zakljucaj(int $id): ?array
    {
        return $this->db->jedan(
            'SELECT id, naziv, radi_od, radi_do, aktivno FROM parkiralista WHERE id = :id FOR UPDATE',
            ['id' => $id],
        );
    }

    /** @return list<string> */
    public function gradovi(): array
    {
        return array_column(
            $this->db->svi('SELECT DISTINCT grad FROM parkiralista WHERE aktivno = 1 ORDER BY grad'),
            'grad',
        );
    }

    /** @param array<string, mixed> $p */
    public function stvori(array $p): int
    {
        return $this->db->umetni(
            'INSERT INTO parkiralista (naziv, adresa, grad, geografska_sirina, geografska_duzina, radi_od, radi_do)
             VALUES (:naziv, :adresa, :grad, :sirina, :duzina, :radi_od, :radi_do)',
            [
                'naziv'   => $p['naziv'],
                'adresa'  => $p['adresa'],
                'grad'    => $p['grad'],
                'sirina'  => $p['geografska_sirina'],
                'duzina'  => $p['geografska_duzina'],
                'radi_od' => $p['radi_od'],
                'radi_do' => $p['radi_do'],
            ],
        );
    }

    /** @param array<string, mixed> $polja samo dopušteni stupci (provjerava servis) */
    public function azuriraj(int $id, array $polja): void
    {
        $dopusteno = ['naziv', 'adresa', 'grad', 'geografska_sirina', 'geografska_duzina', 'radi_od', 'radi_do',
            'aktivno', 'geokodirano', 'geokod_adresa'];
        $set = [];
        $parametri = ['id' => $id];
        foreach ($polja as $stupac => $vrijednost) {
            if (in_array($stupac, $dopusteno, true)) {
                $set[] = "$stupac = :$stupac";
                $parametri[$stupac] = $vrijednost;
            }
        }
        if ($set !== []) {
            $this->db->izvrsi('UPDATE parkiralista SET ' . implode(', ', $set) . ' WHERE id = :id', $parametri);
        }
    }

    /** Ima li parkiralište vozila ili aktivnih rezervacija koje još nisu završile? */
    public function uUporabi(int $id): bool
    {
        $sada = Vrijeme::zaBazu(Vrijeme::sada());

        return $this->db->vrijednost(
            "SELECT 1 FROM parkirna_mjesta m
             WHERE m.parkiraliste_id = :id
               AND (EXISTS (SELECT 1 FROM parkiranja pk WHERE pk.mjesto_id = m.id AND pk.izlaz IS NULL)
                    OR EXISTS (SELECT 1 FROM rezervacije r WHERE r.mjesto_id = m.id AND r.status = 'aktivna' AND r.kraj > :sada))
             LIMIT 1",
            ['id' => $id, 'sada' => $sada],
        ) !== null;
    }

    // ---- mjesta ----

    /** @return list<array<string, mixed>> mjesta s trenutnim stanjem */
    public function mjesta(int $parkiralisteId, bool $iNeaktivna): array
    {
        $sada = Vrijeme::zaBazu(Vrijeme::sada());

        return $this->db->svi(
            "SELECT m.id, m.parkiraliste_id, m.oznaka, m.tip, m.aktivno,
                    EXISTS (SELECT 1 FROM parkiranja pk WHERE pk.mjesto_id = m.id AND pk.izlaz IS NULL) AS zauzeto,
                    EXISTS (SELECT 1 FROM rezervacije r WHERE r.mjesto_id = m.id AND r.status = 'aktivna'
                              AND r.pocetak <= :s1 AND r.kraj > :s2) AS rezervirano
             FROM parkirna_mjesta m
             WHERE m.parkiraliste_id = :id" . ($iNeaktivna ? '' : ' AND m.aktivno = 1') . '
             ORDER BY CHAR_LENGTH(m.oznaka), m.oznaka',
            ['s1' => $sada, 's2' => $sada, 'id' => $parkiralisteId],
        );
    }

    /**
     * Aktivna mjesta s podacima potrebnima za dostupnost u terminu [od, do).
     *
     * @return list<array<string, mixed>>
     */
    public function mjestaZaTermin(int $parkiralisteId, DateTimeImmutable $od, DateTimeImmutable $do, ?string $tip): array
    {
        $parametri = [
            'do' => Vrijeme::zaBazu($do),
            'od' => Vrijeme::zaBazu($od),
            'id' => $parkiralisteId,
        ];
        $tipUvjet = '';
        if ($tip !== null) {
            $tipUvjet = ' AND m.tip = :tip';
            $parametri['tip'] = $tip;
        }

        return $this->db->svi(
            "SELECT m.id, m.oznaka, m.tip,
                    EXISTS (SELECT 1 FROM parkiranja pk WHERE pk.mjesto_id = m.id AND pk.izlaz IS NULL) AS zauzeto,
                    EXISTS (SELECT 1 FROM rezervacije r WHERE r.mjesto_id = m.id AND r.status = 'aktivna'
                              AND r.pocetak < :do AND r.kraj > :od) AS rezervirano
             FROM parkirna_mjesta m
             WHERE m.parkiraliste_id = :id AND m.aktivno = 1" . $tipUvjet . '
             ORDER BY CHAR_LENGTH(m.oznaka), m.oznaka',
            $parametri,
        );
    }

    /** @return array<string, mixed>|null */
    public function mjesto(int $id): ?array
    {
        return $this->db->jedan(
            'SELECT m.id, m.parkiraliste_id, m.oznaka, m.tip, m.aktivno FROM parkirna_mjesta m WHERE m.id = :id',
            ['id' => $id],
        );
    }

    public function stvoriMjesto(int $parkiralisteId, string $oznaka, string $tip): int
    {
        return $this->db->umetni(
            'INSERT INTO parkirna_mjesta (parkiraliste_id, oznaka, tip) VALUES (:p, :oznaka, :tip)',
            ['p' => $parkiralisteId, 'oznaka' => $oznaka, 'tip' => $tip],
        );
    }

    /** @param array<string, mixed> $polja */
    public function azurirajMjesto(int $id, array $polja): void
    {
        $set = [];
        $parametri = ['id' => $id];
        foreach (['oznaka', 'tip', 'aktivno'] as $stupac) {
            if (array_key_exists($stupac, $polja)) {
                $set[] = "$stupac = :$stupac";
                $parametri[$stupac] = $polja[$stupac];
            }
        }
        if ($set !== []) {
            $this->db->izvrsi('UPDATE parkirna_mjesta SET ' . implode(', ', $set) . ' WHERE id = :id', $parametri);
        }
    }

    /** Je li na mjestu vozilo ili ima aktivnu rezervaciju koja još nije završila? */
    public function mjestoUUporabi(int $id): bool
    {
        return $this->db->vrijednost(
            "SELECT 1 FROM parkirna_mjesta m
             WHERE m.id = :id
               AND (EXISTS (SELECT 1 FROM parkiranja pk WHERE pk.mjesto_id = m.id AND pk.izlaz IS NULL)
                    OR EXISTS (SELECT 1 FROM rezervacije r WHERE r.mjesto_id = m.id AND r.status = 'aktivna' AND r.kraj > :sada))",
            ['id' => $id, 'sada' => Vrijeme::zaBazu(Vrijeme::sada())],
        ) !== null;
    }

    // ---- cjenici ----

    /** @return list<array<string, mixed>> */
    public function cjenici(int $parkiralisteId): array
    {
        return $this->db->svi(
            'SELECT id, parkiraliste_id, cijena_po_satu, dnevni_maksimum, vrijedi_od, vrijedi_do
             FROM cjenici WHERE parkiraliste_id = :id ORDER BY vrijedi_od DESC',
            ['id' => $parkiralisteId],
        );
    }

    /** @return array<string, mixed>|null cjenik koji vrijedi u zadanom trenutku */
    public function vazeciCjenik(int $parkiralisteId, DateTimeImmutable $trenutak): ?array
    {
        $t = Vrijeme::zaBazu($trenutak);

        return $this->db->jedan(
            'SELECT id, cijena_po_satu, dnevni_maksimum, vrijedi_od, vrijedi_do FROM cjenici
             WHERE parkiraliste_id = :id AND vrijedi_od <= :t1 AND (vrijedi_do IS NULL OR vrijedi_do > :t2)
             ORDER BY vrijedi_od DESC LIMIT 1',
            ['id' => $parkiralisteId, 't1' => $t, 't2' => $t],
        );
    }

    public function zadnjiPocetakCjenika(int $parkiralisteId): ?string
    {
        $v = $this->db->vrijednost('SELECT MAX(vrijedi_od) FROM cjenici WHERE parkiraliste_id = :id', ['id' => $parkiralisteId]);

        return $v === null ? null : (string) $v;
    }

    /** Novi cjenik; pozivatelj osigurava transakciju. */
    public function dodajCjenik(int $parkiralisteId, float $cijena, ?float $maksimum, DateTimeImmutable $od): int
    {
        $odBaza = Vrijeme::zaBazu($od);
        $this->db->izvrsi(
            'UPDATE cjenici SET vrijedi_do = :od1 WHERE parkiraliste_id = :id AND (vrijedi_do IS NULL OR vrijedi_do > :od2)',
            ['od1' => $odBaza, 'id' => $parkiralisteId, 'od2' => $odBaza],
        );

        return $this->db->umetni(
            'INSERT INTO cjenici (parkiraliste_id, cijena_po_satu, dnevni_maksimum, vrijedi_od) VALUES (:id, :c, :m, :od)',
            ['id' => $parkiralisteId, 'c' => number_format($cijena, 2, '.', ''), 'm' => $maksimum === null ? null : number_format($maksimum, 2, '.', ''), 'od' => $odBaza],
        );
    }

    /** @return array<string, mixed>|null */
    public function cjenik(int $id): ?array
    {
        return $this->db->jedan(
            'SELECT id, parkiraliste_id, cijena_po_satu, dnevni_maksimum, vrijedi_od, vrijedi_do FROM cjenici WHERE id = :id',
            ['id' => $id],
        );
    }
}
