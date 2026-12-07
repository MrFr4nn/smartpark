<?php

declare(strict_types=1);

namespace SmartPark\Repositories;

use SmartPark\Core\Database;
use SmartPark\Core\Uvjeti;
use SmartPark\Core\Vrijeme;

final class ObavijestRepository
{
    private const SELECT = "SELECT o.id, o.kategorija_id, o.autor_id, o.parkiraliste_id, o.naslov, o.sazetak, o.sadrzaj,
                                   o.status, o.objavljeno, o.stvoreno, o.azurirano,
                                   k.naziv AS kategorija_naziv, CONCAT(a.ime, ' ', a.prezime) AS autor,
                                   p.naziv AS parkiraliste_naziv, s.naziv_datoteke
                            FROM obavijesti o
                            JOIN kategorije k ON k.id = o.kategorija_id
                            JOIN korisnici a ON a.id = o.autor_id
                            LEFT JOIN parkiralista p ON p.id = o.parkiraliste_id
                            LEFT JOIN slike s ON s.obavijest_id = o.id";

    private const OD = ' FROM obavijesti o JOIN kategorije k ON k.id = o.kategorija_id ';

    public function __construct(private readonly Database $db)
    {
    }

    /** Uvjet "javno vidljiva": objavljena i datum objave nije u budućnosti. */
    private static function javniUvjet(Uvjeti $u): void
    {
        $u->dodaj("o.status = 'objavljena' AND o.objavljeno <= ?", Vrijeme::zaBazu(Vrijeme::sada()));
    }

    /**
     * @param array{pretraga?: ?string, kategorija_id?: ?int, parkiraliste_id?: ?int, status?: ?string, autor_id?: ?int} $f
     */
    private static function filtri(Uvjeti $u, array $f): void
    {
        if (!empty($f['pretraga'])) {
            $q = Uvjeti::like($f['pretraga']);
            $u->dodaj('o.naslov LIKE ? OR o.sazetak LIKE ? OR o.sadrzaj LIKE ?', $q, $q, $q);
        }
        if (!empty($f['kategorija_id'])) {
            $u->dodaj('o.kategorija_id = ?', $f['kategorija_id']);
        }
        if (!empty($f['parkiraliste_id'])) {
            $u->dodaj('o.parkiraliste_id = ?', $f['parkiraliste_id']);
        }
        if (!empty($f['status'])) {
            $u->dodaj('o.status = ?', $f['status']);
        }
        if (!empty($f['autor_id'])) {
            $u->dodaj('o.autor_id = ?', $f['autor_id']);
        }
    }

    /**
     * @param array<string, mixed> $f
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function javniPopis(array $f, int $limit, int $offset): array
    {
        $u = new Uvjeti();
        self::javniUvjet($u);
        self::filtri($u, $f);

        return $this->popis($u, 'o.objavljeno DESC, o.id DESC', $limit, $offset);
    }

    /**
     * @param array<string, mixed> $f
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function cmsPopis(array $f, int $limit, int $offset): array
    {
        $u = new Uvjeti();
        self::filtri($u, $f);

        return $this->popis($u, 'o.azurirano DESC, o.id DESC', $limit, $offset);
    }

    /** @return array{0: list<array<string, mixed>>, 1: int} */
    private function popis(Uvjeti $u, string $redoslijed, int $limit, int $offset): array
    {
        $ukupno = (int) $this->db->vrijednost('SELECT COUNT(*)' . self::OD . 'WHERE ' . $u->sql(), $u->parametri());
        $redovi = $this->db->svi(
            self::SELECT . ' WHERE ' . $u->sql() . ' ORDER BY ' . $redoslijed . ' LIMIT :limit OFFSET :offset',
            $u->parametri() + ['limit' => $limit, 'offset' => $offset],
        );

        return [$redovi, $ukupno];
    }

    /** @return array<string, mixed>|null samo ako je javno vidljiva */
    public function nadjiJavnu(int $id): ?array
    {
        $u = new Uvjeti();
        self::javniUvjet($u);
        $u->dodaj('o.id = ?', $id);

        return $this->db->jedan(self::SELECT . ' WHERE ' . $u->sql(), $u->parametri());
    }

    /** @return array<string, mixed>|null bez obzira na status (CMS) */
    public function nadji(int $id): ?array
    {
        return $this->db->jedan(self::SELECT . ' WHERE o.id = :id', ['id' => $id]);
    }

    /** @param array<string, mixed> $p */
    public function stvori(array $p): int
    {
        return $this->db->umetni(
            'INSERT INTO obavijesti (kategorija_id, autor_id, parkiraliste_id, naslov, sazetak, sadrzaj, status, objavljeno)
             VALUES (:kategorija, :autor, :parkiraliste, :naslov, :sazetak, :sadrzaj, :status, :objavljeno)',
            [
                'kategorija'   => $p['kategorija_id'],
                'autor'        => $p['autor_id'],
                'parkiraliste' => $p['parkiraliste_id'],
                'naslov'       => $p['naslov'],
                'sazetak'      => $p['sazetak'],
                'sadrzaj'      => $p['sadrzaj'],
                'status'       => $p['status'],
                'objavljeno'   => $p['objavljeno'],
            ],
        );
    }

    /** @param array<string, mixed> $polja */
    public function azuriraj(int $id, array $polja): void
    {
        $dopusteno = ['kategorija_id', 'parkiraliste_id', 'naslov', 'sazetak', 'sadrzaj', 'status', 'objavljeno'];
        $set = [];
        $parametri = ['id' => $id];
        foreach ($polja as $stupac => $vrijednost) {
            if (in_array($stupac, $dopusteno, true)) {
                $set[] = "$stupac = :$stupac";
                $parametri[$stupac] = $vrijednost;
            }
        }
        if ($set !== []) {
            // azurirano se mijenja i kad se promijeni samo slika, pa ga postavljamo izričito
            $set[] = 'azurirano = CURRENT_TIMESTAMP';
            $this->db->izvrsi('UPDATE obavijesti SET ' . implode(', ', $set) . ' WHERE id = :id', $parametri);
        }
    }

    public function oznaciIzmjenu(int $id): void
    {
        $this->db->izvrsi('UPDATE obavijesti SET azurirano = CURRENT_TIMESTAMP WHERE id = :id', ['id' => $id]);
    }

    public function obrisi(int $id): void
    {
        $this->db->izvrsi('DELETE FROM obavijesti WHERE id = :id', ['id' => $id]);
    }

    // ---- slike ----

    /** @return array<string, mixed>|null slika s podacima o obavijesti (za posluživanje i provjeru prava) */
    public function slikaPoDatoteci(string $naziv): ?array
    {
        return $this->db->jedan(
            'SELECT s.id, s.obavijest_id, s.naziv_datoteke, s.mime_tip, s.velicina,
                    o.status, o.objavljeno, o.autor_id
             FROM slike s JOIN obavijesti o ON o.id = s.obavijest_id
             WHERE s.naziv_datoteke = :n',
            ['n' => $naziv],
        );
    }

    /** @return array<string, mixed>|null */
    public function slikaObavijesti(int $obavijestId): ?array
    {
        return $this->db->jedan(
            'SELECT id, naziv_datoteke, mime_tip, velicina FROM slike WHERE obavijest_id = :o',
            ['o' => $obavijestId],
        );
    }

    public function obrisiSliku(int $obavijestId): void
    {
        $this->db->izvrsi('DELETE FROM slike WHERE obavijest_id = :o', ['o' => $obavijestId]);
    }

    public function spremiSliku(int $obavijestId, string $naziv, string $izvorni, string $mime, int $velicina): void
    {
        $this->db->umetni(
            'INSERT INTO slike (obavijest_id, naziv_datoteke, izvorni_naziv, mime_tip, velicina)
             VALUES (:o, :n, :i, :m, :v)',
            ['o' => $obavijestId, 'n' => $naziv, 'i' => $izvorni, 'm' => $mime, 'v' => $velicina],
        );
    }
}
