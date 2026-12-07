<?php

declare(strict_types=1);

namespace SmartPark\Services;

/**
 * Ograničenje neuspjelih prijava: najviše 5 pokušaja za isti e-mail u 15 minuta.
 * Brojač je u datotekama (storage/cache/prijave), a ime datoteke je hash e-maila.
 */
final class PrijavaLimiter
{
    public const NAJVISE_POKUSAJA = 5;
    public const PROZOR_SEKUNDI = 900;

    public function __construct(private readonly string $mapa)
    {
    }

    /** @return int sekundi do ponovnog pokušaja, 0 ako prijava nije blokirana */
    public function blokiranoJos(string $email): int
    {
        $pokusaji = $this->procitaj($email);
        if (count($pokusaji) < self::NAJVISE_POKUSAJA) {
            return 0;
        }

        return max(1, min($pokusaji) + self::PROZOR_SEKUNDI - time());
    }

    public function zabiljeziNeuspjeh(string $email): void
    {
        $this->uredi($email, static function (array $pokusaji): array {
            $pokusaji[] = time();

            return $pokusaji;
        });
    }

    public function ocisti(string $email): void
    {
        $datoteka = $this->datoteka($email);
        if (is_file($datoteka)) {
            @unlink($datoteka);
        }
    }

    private function datoteka(string $email): string
    {
        return $this->mapa . '/' . hash('sha256', mb_strtolower(trim($email))) . '.json';
    }

    /** @return list<int> vremena neuspjelih pokušaja unutar prozora */
    private function procitaj(string $email): array
    {
        $datoteka = $this->datoteka($email);
        if (!is_file($datoteka)) {
            return [];
        }

        return self::filtriraj(json_decode((string) @file_get_contents($datoteka), true));
    }

    /** @param callable(list<int>): list<int> $promjena */
    private function uredi(string $email, callable $promjena): void
    {
        $f = fopen($this->datoteka($email), 'c+');
        if ($f === false) {
            return;
        }
        try {
            flock($f, LOCK_EX);
            $pokusaji = self::filtriraj(json_decode((string) stream_get_contents($f), true));
            $pokusaji = $promjena($pokusaji);
            ftruncate($f, 0);
            rewind($f);
            fwrite($f, json_encode($pokusaji));
        } finally {
            flock($f, LOCK_UN);
            fclose($f);
        }
    }

    /** @return list<int> */
    private static function filtriraj(mixed $podaci): array
    {
        if (!is_array($podaci)) {
            return [];
        }
        $granica = time() - self::PROZOR_SEKUNDI;

        return array_values(array_filter($podaci, static fn ($t) => is_int($t) && $t > $granica));
    }
}
