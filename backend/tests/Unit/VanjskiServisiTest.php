<?php

declare(strict_types=1);

namespace SmartPark\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use SmartPark\External\OpenMeteoKlijent;
use SmartPark\External\VanjskiServisIznimka;

/** Obrada odgovora Open-Meteo: ispravan odgovor, greška servisa i neispravna struktura. */
final class VanjskiServisiTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function openMeteo(): array
    {
        $vremena = [];
        for ($h = 0; $h < 48; $h++) {
            $vremena[] = (new DateTimeImmutable('2026-12-08 00:00'))->modify("+$h hours")->format('Y-m-d\TH:i');
        }

        return [
            'current' => ['time' => '2026-12-08T10:15', 'temperature_2m' => 3.4, 'precipitation' => 0, 'weather_code' => 3, 'wind_speed_10m' => 11.2],
            'hourly'  => [
                'time'                      => $vremena,
                'temperature_2m'            => array_fill(0, 48, 4.1),
                'precipitation_probability' => array_fill(0, 48, 10),
                'weather_code'              => array_fill(0, 48, 61),
            ],
        ];
    }

    public function testOpenMeteoIspravanOdgovor(): void
    {
        $r = OpenMeteoKlijent::procitaj(self::openMeteo(), new DateTimeImmutable('2026-12-08 10:15'));
        self::assertSame(3.4, $r['trenutno']['temperatura']);
        self::assertSame('Oblačno', $r['trenutno']['opis']);
        self::assertCount(12, $r['po_satima']);
        self::assertStringStartsWith('2026-12-08T11:00', $r['po_satima'][0]['vrijeme']);
        self::assertSame('Slaba kiša', $r['po_satima'][0]['opis']);
    }

    public function testOpenMeteoNedostajePolje(): void
    {
        $odgovor = self::openMeteo();
        unset($odgovor['current']['temperature_2m']);
        $this->expectException(VanjskiServisIznimka::class);
        OpenMeteoKlijent::procitaj($odgovor, new DateTimeImmutable('2026-12-08 10:15'));
    }

    public function testOpenMeteoNizoviRazliciteDuljine(): void
    {
        $odgovor = self::openMeteo();
        array_pop($odgovor['hourly']['temperature_2m']);
        $this->expectException(VanjskiServisIznimka::class);
        OpenMeteoKlijent::procitaj($odgovor, new DateTimeImmutable('2026-12-08 10:15'));
    }

    public function testOpenMeteoGreskaServisa(): void
    {
        $this->expectException(VanjskiServisIznimka::class);
        OpenMeteoKlijent::procitaj(['error' => true, 'reason' => 'Invalid coordinates'], new DateTimeImmutable());
    }
}
