<?php

declare(strict_types=1);

namespace SmartPark\Core;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/** Pomoćne funkcije za datume i vremena (vremenska zona aplikacije: Europe/Zagreb). */
final class Vrijeme
{
    private static ?DateTimeImmutable $fiksnoSada = null;

    public static function zona(): DateTimeZone
    {
        return new DateTimeZone(date_default_timezone_get());
    }

    public static function sada(): DateTimeImmutable
    {
        return self::$fiksnoSada ?? new DateTimeImmutable('now', self::zona());
    }

    /** Samo za testove: fiksira "sada". */
    public static function postaviSada(?DateTimeImmutable $sada): void
    {
        self::$fiksnoSada = $sada;
    }

    public static function zaBazu(DateTimeImmutable $d): string
    {
        return $d->setTimezone(self::zona())->format('Y-m-d H:i:s');
    }

    /** DATETIME iz baze -> ISO 8601 s vremenskom zonom. */
    public static function iso(?string $izBaze): ?string
    {
        if ($izBaze === null) {
            return null;
        }

        return (new DateTimeImmutable($izBaze, self::zona()))->format(DATE_ATOM);
    }

    public static function izBaze(string $izBaze): DateTimeImmutable
    {
        return new DateTimeImmutable($izBaze, self::zona());
    }

    /** Prihvaća "2026-12-10T09:00", sa sekundama i/ili vremenskom zonom. */
    public static function parsirajDatumVrijeme(string $tekst): ?DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})?$/', $tekst)) {
            return null;
        }

        return self::stvori($tekst)?->setTimezone(self::zona());
    }

    /** Prihvaća "2026-12-10"; vraća početak dana. */
    public static function parsirajDatum(string $tekst): ?DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tekst)) {
            return null;
        }

        return self::stvori($tekst . ' 00:00:00');
    }

    /** "06:00:00" -> "06:00" */
    public static function satMinuta(string $vrijemeIzBaze): string
    {
        return substr($vrijemeIzBaze, 0, 5);
    }

    /** "06:30" ili "06:30:00" -> 390; "24:00" -> 1440 */
    public static function minuteDana(string $vrijeme): int
    {
        [$h, $m] = array_map('intval', explode(':', $vrijeme));

        return $h * 60 + $m;
    }

    private static function stvori(string $tekst): ?DateTimeImmutable
    {
        try {
            $d = new DateTimeImmutable($tekst, self::zona());
        } catch (Exception) {
            return null;
        }
        $greske = DateTimeImmutable::getLastErrors();
        if ($greske !== false && ($greske['warning_count'] > 0 || $greske['error_count'] > 0)) {
            return null; // npr. 2026-02-30
        }

        return $d;
    }
}
