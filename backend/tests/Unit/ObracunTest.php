<?php

declare(strict_types=1);

namespace SmartPark\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SmartPark\Services\Obracun;

final class ObracunTest extends TestCase
{
    /** @return array<string, array{int, float, ?float, float}> */
    public static function slucajevi(): array
    {
        return [
            // iz seed.sql (cjenik Centar 2,00 €/h, max 14 €)
            '100 min = 2 sata'               => [100, 2.00, 14.00, 4.00],
            '540 min ograniceno maksimumom'  => [540, 2.00, 14.00, 14.00],
            '55 min = 1 sat'                 => [55, 2.00, 14.00, 2.00],
            '130 min Kolodvor'               => [130, 1.50, 10.00, 4.50],
            '500 min Sisak max 6'            => [500, 1.00, 6.00, 6.00],
            // rubni slučajevi
            '0 min = najmanje 1 sat'         => [0, 2.00, 14.00, 2.00],
            'tocno 60 min = 1 sat'           => [60, 2.00, null, 2.00],
            '61 min = 2 sata'                => [61, 2.00, null, 4.00],
            'bez maksimuma 10 sati'          => [600, 2.00, null, 20.00],
            'tocno 24 h'                     => [1440, 2.00, 14.00, 14.00],
            '24 h + 1 min'                   => [1441, 2.00, 14.00, 16.00],
            '2 dana + 3 sata'                => [2 * 1440 + 180, 2.00, 14.00, 34.00],
            'bez maksimuma 25 h'             => [1500, 1.00, null, 25.00],
            'decimalna cijena bez greske'    => [180, 0.10, null, 0.30],
            'besplatno'                      => [300, 0.00, null, 0.00],
        ];
    }

    #[DataProvider('slucajevi')]
    public function testIzracun(int $minute, float $cijena, ?float $max, float $ocekivano): void
    {
        self::assertSame($ocekivano, Obracun::izracunaj($minute, $cijena, $max));
    }
}
