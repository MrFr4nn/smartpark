<?php

declare(strict_types=1);

namespace SmartPark\Core;

use RuntimeException;

/**
 * Greška koja se korisniku vraća kao JSON odgovor s HTTP statusom.
 * Poruka mora biti razumljiva korisniku i ne smije sadržavati interne podatke.
 */
final class HttpException extends RuntimeException
{
    /**
     * @param array<string, string> $polja     greške po poljima (validacija)
     * @param array<string, string> $zaglavlja dodatna HTTP zaglavlja (npr. Retry-After)
     */
    public function __construct(
        public readonly int $status,
        public readonly string $kod,
        string $poruka,
        public readonly array $polja = [],
        public readonly array $zaglavlja = [],
    ) {
        parent::__construct($poruka);
    }

    /** @param array<string, string> $polja */
    public static function validacija(array $polja, string $poruka = 'Neka polja nisu ispravno popunjena.'): self
    {
        return new self(400, 'VALIDACIJA', $poruka, $polja);
    }

    public static function nijePronadeno(string $poruka = 'Traženi zapis ne postoji.'): self
    {
        return new self(404, 'NIJE_PRONADENO', $poruka);
    }

    public static function nijePrijavljen(): self
    {
        return new self(401, 'NIJE_PRIJAVLJEN', 'Za ovu radnju potrebno je prijaviti se.');
    }

    public static function zabranjeno(string $poruka = 'Nemate ovlast za ovu radnju.'): self
    {
        return new self(403, 'ZABRANJENO', $poruka);
    }

    public static function sukob(string $kod, string $poruka): self
    {
        return new self(409, $kod, $poruka);
    }
}
