<?php

declare(strict_types=1);

namespace SmartPark\Services;

use SmartPark\Core\Vrijeme;
use SmartPark\External\NominatimKlijent;
use SmartPark\External\VanjskiServisIznimka;
use SmartPark\Repositories\ParkiralisteRepository;

/**
 * Geokodiranje adrese parkirališta (Nominatim). Rezultat se sprema u bazu
 * (koordinate, pronađena adresa i vrijeme zadnjeg uspješnog dohvata), pa se servis
 * poziva samo kad se adresa promijeni ili kad administrator to izričito zatraži.
 */
final class GeokodiranjeServis
{
    public function __construct(
        private readonly NominatimKlijent $nominatim,
        private readonly ParkiralisteRepository $parkiralista,
    ) {
    }

    /** @return array{uspjeh: bool, poruka: ?string} */
    public function geokodirajParkiraliste(int $id, string $adresa, string $grad): array
    {
        try {
            $rezultat = $this->nominatim->geokodiraj($adresa, $grad);
        } catch (VanjskiServisIznimka $e) {
            return ['uspjeh' => false, 'poruka' => self::poruka($e)];
        }

        $this->parkiralista->azuriraj($id, [
            'geografska_sirina' => number_format($rezultat['sirina'], 7, '.', ''),
            'geografska_duzina' => number_format($rezultat['duzina'], 7, '.', ''),
            'geokodirano'       => Vrijeme::zaBazu(Vrijeme::sada()),
            'geokod_adresa'     => $rezultat['naziv'],
        ]);

        return ['uspjeh' => true, 'poruka' => null];
    }

    public static function poruka(VanjskiServisIznimka $e): string
    {
        return match ($e->razlog) {
            VanjskiServisIznimka::NIJE_PRONADENO     => 'Adresa nije pronađena. Provjerite adresu ili unesite koordinate ručno.',
            VanjskiServisIznimka::NEISPRAVAN_ODGOVOR => 'Servis za geokodiranje vratio je neispravan odgovor. Koordinate možete unijeti ručno.',
            default                                  => 'Servis za geokodiranje trenutno nije dostupan. Koordinate možete unijeti ručno.',
        };
    }
}
