<?php

declare(strict_types=1);

namespace SmartPark\External;

use JsonException;

/** HTTP GET prema vanjskim servisima (cURL) s vremenskim ograničenjem i dekodiranjem JSON-a. */
class HttpKlijent
{
    /**
     * @param array<string, string|int|float> $parametri
     * @param list<string> $zaglavlja
     */
    public function dohvatiJson(string $url, array $parametri, array $zaglavlja, int $timeoutSekundi): mixed
    {
        $ch = curl_init($url . '?' . http_build_query($parametri, '', '&', PHP_QUERY_RFC3986));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_CONNECTTIMEOUT  => min(3, $timeoutSekundi),
            CURLOPT_TIMEOUT         => $timeoutSekundi,
            CURLOPT_FOLLOWLOCATION  => false,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER  => true,
            CURLOPT_SSL_VERIFYHOST  => 2,
            CURLOPT_HTTPHEADER      => array_merge(['Accept: application/json'], $zaglavlja),
            CURLOPT_ENCODING        => '',
        ]);
        $tijelo = curl_exec($ch);
        $greska = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($tijelo === false) {
            throw new VanjskiServisIznimka(VanjskiServisIznimka::NEDOSTUPAN, 'Servis ne odgovara: ' . $greska);
        }
        if ($status !== 200) {
            throw new VanjskiServisIznimka(VanjskiServisIznimka::NEDOSTUPAN, 'Servis je vratio HTTP ' . $status);
        }

        try {
            return json_decode((string) $tijelo, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new VanjskiServisIznimka(VanjskiServisIznimka::NEISPRAVAN_ODGOVOR, 'Odgovor nije valjan JSON.');
        }
    }
}
