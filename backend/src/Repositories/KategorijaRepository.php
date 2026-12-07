<?php

declare(strict_types=1);

namespace SmartPark\Repositories;

use SmartPark\Core\Database;
use SmartPark\Core\Vrijeme;

final class KategorijaRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function svi(): array
    {
        return $this->db->svi(
            "SELECT k.id, k.naziv,
                    COALESCE(SUM(o.status = 'objavljena' AND o.objavljeno <= :sada), 0) AS broj_objavljenih,
                    COUNT(o.id) AS broj_obavijesti
             FROM kategorije k
             LEFT JOIN obavijesti o ON o.kategorija_id = k.id
             GROUP BY k.id, k.naziv
             ORDER BY k.naziv",
            ['sada' => Vrijeme::zaBazu(Vrijeme::sada())],
        );
    }

    /** @return array<string, mixed>|null */
    public function nadji(int $id): ?array
    {
        return $this->db->jedan(
            "SELECT k.id, k.naziv,
                    COALESCE(SUM(o.status = 'objavljena' AND o.objavljeno <= :sada), 0) AS broj_objavljenih,
                    COUNT(o.id) AS broj_obavijesti
             FROM kategorije k
             LEFT JOIN obavijesti o ON o.kategorija_id = k.id
             WHERE k.id = :id
             GROUP BY k.id, k.naziv",
            ['sada' => Vrijeme::zaBazu(Vrijeme::sada()), 'id' => $id],
        );
    }

    public function postoji(int $id): bool
    {
        return $this->db->vrijednost('SELECT 1 FROM kategorije WHERE id = :id', ['id' => $id]) !== null;
    }

    public function stvori(string $naziv): int
    {
        return $this->db->umetni('INSERT INTO kategorije (naziv) VALUES (:n)', ['n' => $naziv]);
    }

    public function preimenuj(int $id, string $naziv): void
    {
        $this->db->izvrsi('UPDATE kategorije SET naziv = :n WHERE id = :id', ['n' => $naziv, 'id' => $id]);
    }

    public function brojObavijesti(int $id): int
    {
        return (int) $this->db->vrijednost('SELECT COUNT(*) FROM obavijesti WHERE kategorija_id = :id', ['id' => $id]);
    }

    public function obrisi(int $id): void
    {
        $this->db->izvrsi('DELETE FROM kategorije WHERE id = :id', ['id' => $id]);
    }
}
