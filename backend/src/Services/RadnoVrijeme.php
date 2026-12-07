<?php

declare(strict_types=1);

namespace SmartPark\Services;

use DateTimeImmutable;
use SmartPark\Core\Vrijeme;

/** Provjere radnog vremena parkirališta (radi_od – radi_do; "24:00" znači do kraja dana). */
final class RadnoVrijeme
{
    public static function radiCijeliDan(string $radiOd, string $radiDo): bool
    {
        return Vrijeme::minuteDana($radiOd) === 0 && Vrijeme::minuteDana($radiDo) >= 1440;
    }

    public static function otvorenoU(string $radiOd, string $radiDo, DateTimeImmutable $trenutak): bool
    {
        $m = Vrijeme::minuteDana($trenutak->format('H:i'));

        return $m >= Vrijeme::minuteDana($radiOd) && $m < Vrijeme::minuteDana($radiDo);
    }

    /**
     * Je li cijeli termin [pocetak, kraj) unutar radnog vremena?
     * Termin mora biti unutar istog dana, osim kod parkirališta koja rade 00:00–24:00.
     */
    public static function pokrivaTermin(string $radiOd, string $radiDo, DateTimeImmutable $pocetak, DateTimeImmutable $kraj): bool
    {
        if ($kraj <= $pocetak) {
            return false;
        }
        if (self::radiCijeliDan($radiOd, $radiDo)) {
            return true;
        }

        $pocetakMin = Vrijeme::minuteDana($pocetak->format('H:i'));
        if ($kraj->format('Y-m-d') === $pocetak->format('Y-m-d')) {
            $krajMin = Vrijeme::minuteDana($kraj->format('H:i'));
        } elseif ($kraj->format('H:i') === '00:00' && $kraj->format('Y-m-d') === $pocetak->modify('+1 day')->format('Y-m-d')) {
            $krajMin = 1440; // do ponoći
        } else {
            return false;
        }

        return $pocetakMin >= Vrijeme::minuteDana($radiOd) && $krajMin <= Vrijeme::minuteDana($radiDo);
    }
}
