<?php

declare(strict_types=1);

namespace SmartPark\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SmartPark\Services\RadnoVrijeme;

final class RadnoVrijemeTest extends TestCase
{
    private static function t(string $s): DateTimeImmutable
    {
        return new DateTimeImmutable($s);
    }

    public function testTerminUnutarRadnogVremena(): void
    {
        self::assertTrue(RadnoVrijeme::pokrivaTermin('06:00:00', '22:00:00', self::t('2026-12-10 06:00'), self::t('2026-12-10 22:00')));
        self::assertTrue(RadnoVrijeme::pokrivaTermin('06:00:00', '22:00:00', self::t('2026-12-10 09:00'), self::t('2026-12-10 11:00')));
    }

    public function testTerminIzvanRadnogVremena(): void
    {
        self::assertFalse(RadnoVrijeme::pokrivaTermin('06:00:00', '22:00:00', self::t('2026-12-10 05:30'), self::t('2026-12-10 07:00')));
        self::assertFalse(RadnoVrijeme::pokrivaTermin('06:00:00', '22:00:00', self::t('2026-12-10 21:00'), self::t('2026-12-10 22:30')));
        self::assertFalse(RadnoVrijeme::pokrivaTermin('06:00:00', '22:00:00', self::t('2026-12-10 21:00'), self::t('2026-12-11 07:00')));
    }

    public function testDoPonociKodRadaDo24(): void
    {
        self::assertTrue(RadnoVrijeme::pokrivaTermin('07:00:00', '24:00:00', self::t('2026-12-10 22:00'), self::t('2026-12-11 00:00')));
        self::assertFalse(RadnoVrijeme::pokrivaTermin('07:00:00', '23:00:00', self::t('2026-12-10 22:00'), self::t('2026-12-11 00:00')));
    }

    public function testCijeliDanDopustaPrijelazPrekoPonoci(): void
    {
        self::assertTrue(RadnoVrijeme::radiCijeliDan('00:00:00', '24:00:00'));
        self::assertTrue(RadnoVrijeme::pokrivaTermin('00:00:00', '24:00:00', self::t('2026-12-10 22:00'), self::t('2026-12-11 08:00')));
    }

    public function testKrajPrijePocetka(): void
    {
        self::assertFalse(RadnoVrijeme::pokrivaTermin('00:00:00', '24:00:00', self::t('2026-12-10 10:00'), self::t('2026-12-10 09:00')));
    }

    public function testOtvorenoU(): void
    {
        self::assertTrue(RadnoVrijeme::otvorenoU('06:00:00', '22:00:00', self::t('2026-12-10 06:00')));
        self::assertFalse(RadnoVrijeme::otvorenoU('06:00:00', '22:00:00', self::t('2026-12-10 22:00')));
        self::assertTrue(RadnoVrijeme::otvorenoU('00:00:00', '24:00:00', self::t('2026-12-10 23:59')));
    }
}
