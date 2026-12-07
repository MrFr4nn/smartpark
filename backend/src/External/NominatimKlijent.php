<?php

declare(strict_types=1);

namespace SmartPark\External;

/**
 * Geokodiranje adrese preko Nominatima (OpenStreetMap).
 * Pravila korištenja (https://operations.osmfoundation.org/policies/nominatim/):
 * najviše 1 zahtjev u sekundi, User-Agent koji identificira aplikaciju, bez masovnih upita
 * i spremanje rezultata kako se ista adresa ne bi tražila ponovno.
 */
final class NominatimKlijent
{
    /** @param array<string, mixed> $postavke */
    public function __construct(
        private readonly HttpKlijent $http,
        private readonly array $postavke,
        private readonly string $datotekaZakljucavanja,
    ) {
    }

    /**
     * @return array{sirina: float, duzina: float, naziv: string}
     * @throws VanjskiServisIznimka
     */
    public function geokodiraj(string $adresa, string $grad): array
    {
        $parametri = [
            'street'       => $adresa,
            'city'         => $grad,
            'countrycodes' => 'hr',
            'format'       => 'jsonv2',
            'limit'        => 1,
        ];
        if (!empty($this->postavke['email'])) {
            $parametri['email'] = (string) $this->postavke['email'];
        }

        $odgovor = $this->uzOgranicenje(fn () => $this->http->dohvatiJson(
            (string) $this->postavke['url'],
            $parametri,
            ['User-Agent: ' . $this->postavke['user_agent'], 'Accept-Language: hr'],
            (int) ($this->postavke['timeout'] ?? 5),
        ));

        return self::procitaj($odgovor);
    }

    /**
     * Provjera strukture odgovora: niz s barem jednim rezultatom koji ima lat, lon i display_name.
     *
     * @return array{sirina: float, duzina: float, naziv: string}
     */
    public static function procitaj(mixed $odgovor): array
    {
        if (!is_array($odgovor) || !array_is_list($odgovor)) {
            throw new VanjskiServisIznimka(VanjskiServisIznimka::NEISPRAVAN_ODGOVOR, 'Očekivan je JSON niz rezultata.');
        }
        if ($odgovor === []) {
            throw new VanjskiServisIznimka(VanjskiServisIznimka::NIJE_PRONADENO, 'Adresa nije pronađena.');
        }

        $prvi = $odgovor[0];
        $lat = $prvi['lat'] ?? null;
        $lon = $prvi['lon'] ?? null;
        if (!is_array($prvi) || !is_numeric($lat) || !is_numeric($lon)) {
            throw new VanjskiServisIznimka(VanjskiServisIznimka::NEISPRAVAN_ODGOVOR, 'Rezultat nema koordinate.');
        }
        $lat = (float) $lat;
        $lon = (float) $lon;
        if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
            throw new VanjskiServisIznimka(VanjskiServisIznimka::NEISPRAVAN_ODGOVOR, 'Koordinate su izvan dopuštenog raspona.');
        }

        return [
            'sirina' => round($lat, 7),
            'duzina' => round($lon, 7),
            'naziv'  => mb_substr(is_string($prvi['display_name'] ?? null) ? $prvi['display_name'] : '', 0, 255),
        ];
    }

    /** Najviše jedan zahtjev u sekundi, i kad više PHP procesa radi istodobno (zaključavanje datoteke). */
    private function uzOgranicenje(callable $zahtjev): mixed
    {
        $f = fopen($this->datotekaZakljucavanja, 'c+');
        if ($f === false) {
            return $zahtjev();
        }
        try {
            flock($f, LOCK_EX);
            $zadnji = (float) stream_get_contents($f);
            $cekaj = $zadnji + 1.0 - microtime(true);
            if ($cekaj > 0) {
                usleep((int) ($cekaj * 1_000_000));
            }
            try {
                return $zahtjev();
            } finally {
                ftruncate($f, 0);
                rewind($f);
                fwrite($f, (string) microtime(true));
            }
        } finally {
            flock($f, LOCK_UN);
            fclose($f);
        }
    }
}
