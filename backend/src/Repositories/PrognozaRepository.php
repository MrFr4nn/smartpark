<?php

declare(strict_types=1);

namespace SmartPark\Repositories;

use DateTimeImmutable;
use SmartPark\Core\Database;
use SmartPark\Core\Vrijeme;

/** Spremljeni odgovori Open-Meteo servisa (tablica vremenske_prognoze). */
final class PrognozaRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array{podaci: string, dohvaceno: string}|null */
    public function nadji(int $parkiralisteId): ?array
    {
        return $this->db->jedan(
            'SELECT podaci, dohvaceno FROM vremenske_prognoze WHERE parkiraliste_id = :id',
            ['id' => $parkiralisteId],
        );
    }

    public function spremi(int $parkiralisteId, string $json, DateTimeImmutable $dohvaceno): void
    {
        $this->db->izvrsi(
            'INSERT INTO vremenske_prognoze (parkiraliste_id, podaci, dohvaceno) VALUES (:id, :podaci, :d1)
             ON DUPLICATE KEY UPDATE podaci = VALUES(podaci), dohvaceno = VALUES(dohvaceno)',
            ['id' => $parkiralisteId, 'podaci' => $json, 'd1' => Vrijeme::zaBazu($dohvaceno)],
        );
    }

    public function obrisi(int $parkiralisteId): void
    {
        $this->db->izvrsi('DELETE FROM vremenske_prognoze WHERE parkiraliste_id = :id', ['id' => $parkiralisteId]);
    }
}
