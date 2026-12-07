<?php

declare(strict_types=1);

namespace SmartPark\Services;

/**
 * Obračun parkiranja (usklađeno s formulom u database/seed.sql):
 * - naplaćuje se svaki započeti sat, najmanje jedan sat;
 * - svaka puna 24 sata naplaćuju se najviše dnevnim maksimumom;
 * - ostatak se naplaćuje po satu i također je ograničen dnevnim maksimumom.
 * Računa se u centima kako bi se izbjegle greške zaokruživanja.
 */
final class Obracun
{
    private const MINUTA_U_DANU = 1440;

    public static function izracunaj(int $minute, float $cijenaPoSatu, ?float $dnevniMaksimum): float
    {
        $minute = max(0, $minute);
        $satCenti = (int) round($cijenaPoSatu * 100);
        $maxCenti = $dnevniMaksimum === null ? null : (int) round($dnevniMaksimum * 100);

        $puniDani = intdiv($minute, self::MINUTA_U_DANU);
        $ostatakMinuta = $minute % self::MINUTA_U_DANU;

        $danCenti = 24 * $satCenti;
        if ($maxCenti !== null) {
            $danCenti = min($danCenti, $maxCenti);
        }

        $ostatakSati = (int) ceil($ostatakMinuta / 60);
        if ($puniDani === 0) {
            $ostatakSati = max(1, $ostatakSati);
        }
        $ostatakCenti = $ostatakSati * $satCenti;
        if ($maxCenti !== null) {
            $ostatakCenti = min($ostatakCenti, $maxCenti);
        }

        return ($puniDani * $danCenti + $ostatakCenti) / 100;
    }
}
