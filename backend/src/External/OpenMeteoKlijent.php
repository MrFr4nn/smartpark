<?php

declare(strict_types=1);

namespace SmartPark\External;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Vremenska prognoza s Open-Meteo servisa (https://open-meteo.com, bez API ključa).
 * Besplatna razina je za nekomercijalnu uporabu; prognoza se sprema u bazu na 30 min.
 */
final class OpenMeteoKlijent
{
    private const OPISI = [
        0 => 'Vedro', 1 => 'Pretežno vedro', 2 => 'Djelomično oblačno', 3 => 'Oblačno',
        45 => 'Magla', 48 => 'Magla s injem',
        51 => 'Slaba rosulja', 53 => 'Rosulja', 55 => 'Jaka rosulja',
        56 => 'Ledena rosulja', 57 => 'Jaka ledena rosulja',
        61 => 'Slaba kiša', 63 => 'Kiša', 65 => 'Jaka kiša',
        66 => 'Ledena kiša', 67 => 'Jaka ledena kiša',
        71 => 'Slab snijeg', 73 => 'Snijeg', 75 => 'Jak snijeg', 77 => 'Zrnati snijeg',
        80 => 'Slabi pljuskovi', 81 => 'Pljuskovi', 82 => 'Jaki pljuskovi',
        85 => 'Snježni pljuskovi', 86 => 'Jaki snježni pljuskovi',
        95 => 'Grmljavina', 96 => 'Grmljavina s tučom', 99 => 'Jaka grmljavina s tučom',
    ];

    /** @param array<string, mixed> $postavke */
    public function __construct(private readonly HttpKlijent $http, private readonly array $postavke)
    {
    }

    /**
     * Dohvaća sirovi odgovor i odmah provjerava njegovu strukturu.
     *
     * @return array<string, mixed>
     * @throws VanjskiServisIznimka
     */
    public function dohvati(float $sirina, float $duzina): array
    {
        $odgovor = $this->http->dohvatiJson((string) $this->postavke['url'], [
            'latitude'      => $sirina,
            'longitude'     => $duzina,
            'current'       => 'temperature_2m,precipitation,weather_code,wind_speed_10m',
            'hourly'        => 'temperature_2m,precipitation_probability,weather_code',
            'timezone'      => 'Europe/Zagreb',
            'forecast_days' => 2,
        ], [], (int) ($this->postavke['timeout'] ?? 5));

        self::procitaj($odgovor, new DateTimeImmutable('now', new DateTimeZone('Europe/Zagreb')));

        return $odgovor;
    }

    /**
     * Izdvaja trenutno vrijeme i sljedećih 12 sati iz odgovora.
     * Baca iznimku ako odgovor nema očekivanu strukturu ili potrebna polja.
     *
     * @return array{trenutno: array<string, mixed>, po_satima: list<array<string, mixed>>}
     */
    public static function procitaj(mixed $odgovor, DateTimeImmutable $sada): array
    {
        $neispravno = static fn (string $zasto) => new VanjskiServisIznimka(VanjskiServisIznimka::NEISPRAVAN_ODGOVOR, $zasto);

        if (!is_array($odgovor) || !is_array($odgovor['current'] ?? null) || !is_array($odgovor['hourly'] ?? null)) {
            throw $neispravno('Odgovor nema polja current i hourly.');
        }
        $c = $odgovor['current'];
        foreach (['temperature_2m', 'precipitation', 'wind_speed_10m'] as $polje) {
            if (!is_int($c[$polje] ?? null) && !is_float($c[$polje] ?? null)) {
                throw $neispravno('Nedostaje current.' . $polje);
            }
        }
        if (!is_int($c['weather_code'] ?? null)) {
            throw $neispravno('Nedostaje current.weather_code');
        }

        $h = $odgovor['hourly'];
        $vremena = $h['time'] ?? null;
        $temp = $h['temperature_2m'] ?? null;
        $oborine = $h['precipitation_probability'] ?? null;
        $kodovi = $h['weather_code'] ?? null;
        if (!is_array($vremena) || !is_array($temp) || !is_array($oborine) || !is_array($kodovi)
            || count($vremena) !== count($temp) || count($vremena) !== count($kodovi) || count($vremena) !== count($oborine)) {
            throw $neispravno('Polja hourly nedostaju ili nisu jednake duljine.');
        }

        $zona = $sada->getTimezone();
        $odSata = $sada->setTime((int) $sada->format('H'), 0);
        $poSatima = [];
        foreach ($vremena as $i => $vrijeme) {
            try {
                $t = is_string($vrijeme) ? new DateTimeImmutable($vrijeme, $zona) : null;
            } catch (Exception) {
                $t = null;
            }
            if ($t === null || !is_numeric($temp[$i]) || !is_int($kodovi[$i])) {
                throw $neispravno('Neispravan zapis u hourly.');
            }
            if ($t <= $odSata) {
                continue;
            }
            $poSatima[] = [
                'vrijeme'              => $t->format(DATE_ATOM),
                'temperatura'          => round((float) $temp[$i], 1),
                'vjerojatnost_oborina' => is_numeric($oborine[$i]) ? (int) $oborine[$i] : null,
                'sifra_vremena'        => $kodovi[$i],
                'opis'                 => self::opis($kodovi[$i]),
            ];
            if (count($poSatima) === 12) {
                break;
            }
        }

        return [
            'trenutno' => [
                'temperatura'   => round((float) $c['temperature_2m'], 1),
                'oborine'       => round((float) $c['precipitation'], 1),
                'vjetar'        => round((float) $c['wind_speed_10m'], 1),
                'sifra_vremena' => $c['weather_code'],
                'opis'          => self::opis($c['weather_code']),
            ],
            'po_satima' => $poSatima,
        ];
    }

    public static function opis(int $sifra): string
    {
        return self::OPISI[$sifra] ?? 'Nepoznato';
    }
}
