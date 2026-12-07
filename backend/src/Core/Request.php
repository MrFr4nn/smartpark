<?php

declare(strict_types=1);

namespace SmartPark\Core;

use JsonException;

/** HTTP zahtjev: metoda, putanja, parametri upita, zaglavlja i tijelo. */
final class Request
{
    private ?array $jsonTijelo = null;

    /**
     * @param array<string, mixed>  $query
     * @param array<string, string> $zaglavlja ključevi su malim slovima
     * @param array<string, mixed>  $datoteke
     */
    public function __construct(
        public readonly string $metoda,
        public readonly string $putanja,
        public readonly array $query,
        private readonly array $zaglavlja,
        private readonly string $tijelo,
        public readonly array $datoteke = [],
    ) {
    }

    public static function izGlobala(): self
    {
        $putanja = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $putanja = is_string($putanja) ? rawurldecode($putanja) : '/';

        $zaglavlja = [];
        foreach ($_SERVER as $kljuc => $vrijednost) {
            if (is_string($vrijednost) && str_starts_with($kljuc, 'HTTP_')) {
                $zaglavlja[strtolower(str_replace('_', '-', substr($kljuc, 5)))] = $vrijednost;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $zaglavlja['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $zaglavlja['content-length'] = (string) $_SERVER['CONTENT_LENGTH'];
        }

        $metoda = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        // php://input je prazan za multipart zahtjeve; za ostale se čita jednom
        $tijelo = str_starts_with(strtolower($zaglavlja['content-type'] ?? ''), 'multipart/form-data')
            ? ''
            : (string) file_get_contents('php://input');

        return new self($metoda, $putanja, $_GET, $zaglavlja, $tijelo, $_FILES);
    }

    public function zaglavlje(string $ime): ?string
    {
        return $this->zaglavlja[strtolower($ime)] ?? null;
    }

    /** Parametar upita kao string (ili null ako ga nema ili je prazan). */
    public function parametar(string $ime): ?string
    {
        $v = $this->query[$ime] ?? null;
        if (!is_string($v)) {
            return null;
        }
        $v = trim($v);

        return $v === '' ? null : $v;
    }

    /**
     * Tijelo zahtjeva kao JSON objekt.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if ($this->jsonTijelo !== null) {
            return $this->jsonTijelo;
        }
        if (trim($this->tijelo) === '') {
            return $this->jsonTijelo = [];
        }

        $tip = strtolower($this->zaglavlje('content-type') ?? '');
        if (!str_starts_with($tip, 'application/json')) {
            throw new HttpException(415, 'NEPODRZANI_TIP', 'Tijelo zahtjeva mora biti JSON (Content-Type: application/json).');
        }

        try {
            $podaci = json_decode($this->tijelo, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpException(400, 'NEISPRAVAN_JSON', 'Tijelo zahtjeva nije ispravan JSON.');
        }

        if (!is_array($podaci) || ($podaci !== [] && array_is_list($podaci))) {
            throw new HttpException(400, 'NEISPRAVAN_JSON', 'Tijelo zahtjeva mora biti JSON objekt.');
        }

        return $this->jsonTijelo = $podaci;
    }

    /** Izvorno tijelo (za JSON Schema provjeru, gdje je bitna razlika objekt/niz). */
    public function sirovoTijelo(): string
    {
        return $this->tijelo;
    }
}
