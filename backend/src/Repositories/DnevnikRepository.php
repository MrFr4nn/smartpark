<?php

declare(strict_types=1);

namespace SmartPark\Repositories;

use SmartPark\Core\Database;
use SmartPark\Core\Uvjeti;
use SmartPark\Core\Vrijeme;

final class DnevnikRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    public function zapisi(int $korisnikId, string $radnja, string $entitet, ?int $entitetId): void
    {
        $this->db->umetni(
            'INSERT INTO dnevnik_aktivnosti (korisnik_id, radnja, entitet, entitet_id) VALUES (:k, :r, :e, :id)',
            ['k' => $korisnikId, 'r' => $radnja, 'e' => $entitet, 'id' => $entitetId],
        );
    }

    /**
     * @param array<string, mixed> $f
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function popis(array $f, int $limit, int $offset): array
    {
        $u = new Uvjeti();
        if (!empty($f['radnja'])) {
            $u->dodaj('d.radnja = ?', $f['radnja']);
        }
        if (!empty($f['entitet'])) {
            $u->dodaj('d.entitet = ?', $f['entitet']);
        }
        if (!empty($f['korisnik_id'])) {
            $u->dodaj('d.korisnik_id = ?', $f['korisnik_id']);
        }
        if (!empty($f['od'])) {
            $u->dodaj('d.stvoreno >= ?', Vrijeme::zaBazu($f['od']));
        }
        if (!empty($f['do'])) {
            $u->dodaj('d.stvoreno < ?', Vrijeme::zaBazu($f['do']->modify('+1 day')));
        }

        $ukupno = (int) $this->db->vrijednost('SELECT COUNT(*) FROM dnevnik_aktivnosti d WHERE ' . $u->sql(), $u->parametri());
        $redovi = $this->db->svi(
            'SELECT d.id, d.korisnik_id, d.radnja, d.entitet, d.entitet_id, d.stvoreno,
                    k.ime AS korisnik_ime, k.prezime AS korisnik_prezime
             FROM dnevnik_aktivnosti d JOIN korisnici k ON k.id = d.korisnik_id
             WHERE ' . $u->sql() . ' ORDER BY d.id DESC LIMIT :limit OFFSET :offset',
            $u->parametri() + ['limit' => $limit, 'offset' => $offset],
        );

        return [$redovi, $ukupno];
    }
}
