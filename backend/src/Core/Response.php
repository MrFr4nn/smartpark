<?php

declare(strict_types=1);

namespace SmartPark\Core;

/** HTTP odgovor. JSON uvijek ima oblik {"data": ...} ili {"greska": {...}}. */
final class Response
{
    private const JSON_OPCIJE = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

    /** @param array<string, string> $zaglavlja */
    private function __construct(
        public readonly int $status,
        public readonly ?string $tijelo,
        public readonly array $zaglavlja = [],
        private readonly ?string $datoteka = null,
    ) {
    }

    /** @param array<string, mixed> $dodatno dodatni ključevi na vrhu odgovora (npr. csrf_token) */
    public static function podaci(mixed $podaci, int $status = 200, array $dodatno = []): self
    {
        return self::json(['data' => $podaci] + $dodatno, $status);
    }

    /**
     * @param list<mixed>          $stavke
     * @param array<string, mixed> $meta
     */
    public static function popis(array $stavke, array $meta): self
    {
        return self::json(['data' => $stavke, 'meta' => $meta], 200);
    }

    public static function bezSadrzaja(): self
    {
        return new self(204, null);
    }

    public static function greska(HttpException $e): self
    {
        $greska = ['kod' => $e->kod, 'poruka' => $e->getMessage()];
        if ($e->polja !== []) {
            $greska['polja'] = $e->polja;
        }

        return new self($e->status, json_encode(['greska' => $greska], self::JSON_OPCIJE), $e->zaglavlja + [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }

    public static function datoteka(string $putanja, string $mime, bool $javno): self
    {
        return new self(200, null, [
            'Content-Type'            => $mime,
            'Content-Length'          => (string) filesize($putanja),
            'Content-Disposition'     => 'inline',
            'Cache-Control'           => $javno ? 'public, max-age=86400' : 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], $putanja);
    }

    /** @param array<string, mixed> $sadrzaj cijelo tijelo odgovora (mora sadržavati "data") */
    public static function json(array $sadrzaj, int $status = 200): self
    {
        return new self($status, json_encode($sadrzaj, self::JSON_OPCIJE), [
            'Content-Type' => 'application/json; charset=utf-8',
        ]);
    }

    public function posalji(): void
    {
        http_response_code($this->status);

        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        if ($this->datoteka === null) {
            header('Cache-Control: no-store');
            header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        }
        foreach ($this->zaglavlja as $ime => $vrijednost) {
            header($ime . ': ' . $vrijednost);
        }

        if ($this->status === 204) {
            // 204 nema tijela ni Content-Type (bez default_mimetype PHP bi dodao text/html)
            ini_set('default_mimetype', '');
            header_remove('Content-Type');
            return;
        }
        if ($this->datoteka !== null) {
            readfile($this->datoteka);
            return;
        }
        echo $this->tijelo ?? '';
    }
}
