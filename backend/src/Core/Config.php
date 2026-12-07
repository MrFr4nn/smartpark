<?php

declare(strict_types=1);

namespace SmartPark\Core;

use RuntimeException;

/** Konfiguracija: config.example.php (zadane vrijednosti) + config.local.php (lokalne tajne). */
final class Config
{
    /** @param array<string, mixed> $podaci */
    public function __construct(private readonly array $podaci)
    {
    }

    public static function ucitaj(string $mapa): self
    {
        $zadano = require $mapa . '/config.example.php';
        $lokalno = $mapa . '/config.local.php';
        if (!is_file($lokalno)) {
            throw new RuntimeException('Nedostaje backend/config/config.local.php');
        }

        return new self(array_replace_recursive($zadano, require $lokalno));
    }

    /** Dohvat vrijednosti putanjom s točkama, npr. "vanjski.nominatim.timeout". */
    public function get(string $kljuc, mixed $zadano = null): mixed
    {
        $vrijednost = $this->podaci;
        foreach (explode('.', $kljuc) as $dio) {
            if (!is_array($vrijednost) || !array_key_exists($dio, $vrijednost)) {
                return $zadano;
            }
            $vrijednost = $vrijednost[$dio];
        }

        return $vrijednost;
    }
}
