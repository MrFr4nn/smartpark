<?php

declare(strict_types=1);

namespace SmartPark\Services;

use JsonException;
use SmartPark\Core\HttpException;
use SmartPark\Core\Vrijeme;
use SmartPark\External\OpenMeteoKlijent;
use SmartPark\External\VanjskiServisIznimka;
use SmartPark\Repositories\PrognozaRepository;

/**
 * Vremenska prognoza za parkiralište.
 * - svježi spremljeni podaci (mlađi od cache_minuta) vraćaju se bez poziva servisa;
 * - inače se zove Open-Meteo; uspješan odgovor se sprema s vremenom dohvata;
 * - ako servis ne odgovori ili vrati neispravne podatke, vraćaju se zadnji spremljeni
 *   podaci s oznakom "zastarjelo", a ako njih nema, greška 503.
 */
final class PrognozaServis
{
    public const SIMULACIJE = ['nedostupan', 'neispravno'];

    public function __construct(
        private readonly OpenMeteoKlijent $klijent,
        private readonly PrognozaRepository $prognoze,
        private readonly int $cacheMinuta,
    ) {
    }

    /**
     * @param array<string, mixed> $parkiraliste
     * @param ?string $simulacija samo za demonstraciju kvara (nedostupan | neispravno)
     * @return array<string, mixed>
     */
    public function prognoza(array $parkiraliste, ?string $simulacija = null): array
    {
        $id = (int) $parkiraliste['id'];
        $spremljeno = $this->prognoze->nadji($id);
        $sada = Vrijeme::sada();

        if ($simulacija === null && $spremljeno !== null) {
            $dohvaceno = Vrijeme::izBaze($spremljeno['dohvaceno']);
            if ($dohvaceno > $sada->modify('-' . $this->cacheMinuta . ' minutes')) {
                $podaci = $this->izSpremljenog($spremljeno['podaci']);
                if ($podaci !== null) {
                    return $this->odgovor($id, $podaci, $spremljeno['dohvaceno'], false);
                }
            }
        }

        try {
            $sirovo = match ($simulacija) {
                'nedostupan' => throw new VanjskiServisIznimka(VanjskiServisIznimka::NEDOSTUPAN, 'Simulirani kvar servisa.'),
                'neispravno' => ['current' => ['temperature_2m' => 'n/a'], 'hourly' => []],
                default      => $this->klijent->dohvati((float) $parkiraliste['geografska_sirina'], (float) $parkiraliste['geografska_duzina']),
            };
            $podaci = OpenMeteoKlijent::procitaj($sirovo, $sada);
            $this->prognoze->spremi($id, json_encode($sirovo, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $sada);

            return $this->odgovor($id, $podaci, Vrijeme::zaBazu($sada), false);
        } catch (VanjskiServisIznimka) {
            $podaci = $spremljeno === null ? null : $this->izSpremljenog($spremljeno['podaci']);
            if ($podaci === null) {
                throw new HttpException(503, 'SERVIS_NEDOSTUPAN', 'Vremenska prognoza trenutno nije dostupna. Pokušajte kasnije.');
            }

            return $this->odgovor($id, $podaci, $spremljeno['dohvaceno'], true);
        }
    }

    /** @return array<string, mixed>|null */
    private function izSpremljenog(string $json): ?array
    {
        try {
            return OpenMeteoKlijent::procitaj(json_decode($json, true, 64, JSON_THROW_ON_ERROR), Vrijeme::sada());
        } catch (VanjskiServisIznimka | JsonException) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $podaci
     * @return array<string, mixed>
     */
    private function odgovor(int $id, array $podaci, string $dohvaceno, bool $zastarjelo): array
    {
        return [
            'parkiraliste_id' => $id,
            'dohvaceno'       => Vrijeme::iso($dohvaceno),
            'zastarjelo'      => $zastarjelo,
            'trenutno'        => $podaci['trenutno'],
            'po_satima'       => $podaci['po_satima'],
            'izvor'           => 'Open-Meteo.com',
        ];
    }
}
