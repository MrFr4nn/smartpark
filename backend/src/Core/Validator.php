<?php

declare(strict_types=1);

namespace SmartPark\Core;

use DateTimeImmutable;

/**
 * Provjera ulaznih podataka na poslužitelju.
 * Metode vraćaju očišćenu vrijednost ili null (ako polja nema ili nije ispravno) i skupljaju
 * greške po poljima; provjeri() baca HttpException 400 sa svim greškama odjednom.
 * Vrijednosti se smiju koristiti tek nakon provjeri().
 */
final class Validator
{
    /** @var array<string, string> */
    private array $greske = [];

    /**
     * @param array<string, mixed> $podaci
     * @param bool $izTeksta true za parametre upita (brojevi i logičke vrijednosti stižu kao tekst)
     */
    public function __construct(private readonly array $podaci, private readonly bool $izTeksta = false)
    {
    }

    public function ima(string $polje): bool
    {
        return array_key_exists($polje, $this->podaci);
    }

    public function jeNull(string $polje): bool
    {
        return $this->ima($polje) && $this->podaci[$polje] === null;
    }

    public function tekst(string $polje, int $min = 0, int $max = 65535, bool $obavezno = true): ?string
    {
        $v = $this->podaci[$polje] ?? null;
        if ($v === null || ($this->izTeksta && $v === '')) {
            return $obavezno ? $this->greska($polje, 'Polje je obavezno.') : null;
        }
        if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) {
            return $this->greska($polje, 'Vrijednost mora biti tekst.');
        }
        $v = trim($v);
        if ($v === '' && $obavezno) {
            return $this->greska($polje, 'Polje je obavezno.');
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $v)) {
            return $this->greska($polje, 'Tekst sadrži nedopuštene znakove.');
        }
        $duljina = mb_strlen($v);
        if ($duljina < $min) {
            return $this->greska($polje, sprintf('Mora imati najmanje %d znak%s.', $min, $min === 1 ? '' : 'ova'));
        }
        if ($duljina > $max) {
            return $this->greska($polje, sprintf('Smije imati najviše %d znakova.', $max));
        }

        return $v;
    }

    public function email(string $polje): ?string
    {
        $v = $this->tekst($polje, 3, 190);
        if ($v === null) {
            return null;
        }
        $v = mb_strtolower($v);
        if (filter_var($v, FILTER_VALIDATE_EMAIL) === false) {
            return $this->greska($polje, 'E-mail adresa nije ispravna.');
        }

        return $v;
    }

    /** Lozinka se ne skraćuje (trim); bcrypt koristi najviše 72 bajta. */
    public function lozinka(string $polje, bool $novaLozinka = true): ?string
    {
        $v = $this->podaci[$polje] ?? null;
        if (!is_string($v) || $v === '') {
            return $this->greska($polje, 'Polje je obavezno.');
        }
        if ($novaLozinka && strlen($v) < 8) {
            return $this->greska($polje, 'Lozinka mora imati najmanje 8 znakova.');
        }
        if (strlen($v) > 72) {
            return $this->greska($polje, 'Lozinka je preduga (najviše 72 bajta).');
        }

        return $v;
    }

    public function cijeli(string $polje, ?int $min = null, ?int $max = null, bool $obavezno = true): ?int
    {
        $v = $this->podaci[$polje] ?? null;
        if ($v === null || ($this->izTeksta && $v === '')) {
            return $obavezno ? $this->greska($polje, 'Polje je obavezno.') : null;
        }
        if ($this->izTeksta && is_string($v) && preg_match('/^-?\d{1,10}$/', $v)) {
            $v = (int) $v;
        }
        if (!is_int($v)) {
            return $this->greska($polje, 'Vrijednost mora biti cijeli broj.');
        }
        if ($min !== null && $v < $min) {
            return $this->greska($polje, sprintf('Vrijednost mora biti najmanje %d.', $min));
        }
        if ($max !== null && $v > $max) {
            return $this->greska($polje, sprintf('Vrijednost smije biti najviše %d.', $max));
        }

        return $v;
    }

    /** ID drugog zapisa (pozitivan cijeli broj) */
    public function id(string $polje, bool $obavezno = true): ?int
    {
        return $this->cijeli($polje, 1, 4294967295, $obavezno);
    }

    /** Iznos u eurima: najviše dvije decimale. */
    public function iznos(string $polje, float $min, float $max, bool $obavezno = true): ?float
    {
        $v = $this->podaci[$polje] ?? null;
        if ($v === null) {
            return $obavezno ? $this->greska($polje, 'Polje je obavezno.') : null;
        }
        if ($this->izTeksta && is_string($v) && is_numeric($v)) {
            $v = (float) $v;
        }
        if (!is_int($v) && !is_float($v)) {
            return $this->greska($polje, 'Vrijednost mora biti broj.');
        }
        $v = (float) $v;
        if (abs(round($v, 2) - $v) > 1e-9) {
            return $this->greska($polje, 'Dopuštene su najviše dvije decimale.');
        }
        if ($v < $min || $v > $max) {
            return $this->greska($polje, sprintf('Vrijednost mora biti između %s i %s.', $min, $max));
        }

        return $v;
    }

    public function decimalni(string $polje, float $min, float $max, bool $obavezno = true): ?float
    {
        $v = $this->podaci[$polje] ?? null;
        if ($v === null) {
            return $obavezno ? $this->greska($polje, 'Polje je obavezno.') : null;
        }
        if (!is_int($v) && !is_float($v)) {
            return $this->greska($polje, 'Vrijednost mora biti broj.');
        }
        $v = (float) $v;
        if ($v < $min || $v > $max) {
            return $this->greska($polje, sprintf('Vrijednost mora biti između %s i %s.', $min, $max));
        }

        return $v;
    }

    /** @param list<string> $dopusteno */
    public function izbor(string $polje, array $dopusteno, bool $obavezno = true): ?string
    {
        $v = $this->podaci[$polje] ?? null;
        if ($v === null || ($this->izTeksta && $v === '')) {
            return $obavezno ? $this->greska($polje, 'Polje je obavezno.') : null;
        }
        if (!is_string($v) || !in_array($v, $dopusteno, true)) {
            return $this->greska($polje, 'Dopuštene vrijednosti: ' . implode(', ', $dopusteno) . '.');
        }

        return $v;
    }

    public function logicki(string $polje, bool $obavezno = true): ?bool
    {
        $v = $this->podaci[$polje] ?? null;
        if ($v === null || ($this->izTeksta && $v === '')) {
            return $obavezno ? $this->greska($polje, 'Polje je obavezno.') : null;
        }
        if ($this->izTeksta && is_string($v)) {
            $v = match ($v) {
                '1', 'true'  => true,
                '0', 'false' => false,
                default      => $v,
            };
        }
        if (!is_bool($v)) {
            return $this->greska($polje, 'Vrijednost mora biti true ili false.');
        }

        return $v;
    }

    public function datumVrijeme(string $polje, bool $obavezno = true): ?DateTimeImmutable
    {
        $v = $this->podaci[$polje] ?? null;
        if ($v === null || ($this->izTeksta && $v === '')) {
            return $obavezno ? $this->greska($polje, 'Polje je obavezno.') : null;
        }
        $d = is_string($v) ? Vrijeme::parsirajDatumVrijeme(trim($v)) : null;
        if ($d === null) {
            return $this->greska($polje, 'Neispravan datum i vrijeme (očekivano npr. 2026-12-10T09:00).');
        }

        return $d;
    }

    public function datum(string $polje, bool $obavezno = false): ?DateTimeImmutable
    {
        $v = $this->podaci[$polje] ?? null;
        if ($v === null || ($this->izTeksta && $v === '')) {
            return $obavezno ? $this->greska($polje, 'Polje je obavezno.') : null;
        }
        $d = is_string($v) ? Vrijeme::parsirajDatum(trim($v)) : null;
        if ($d === null) {
            return $this->greska($polje, 'Neispravan datum (očekivano npr. 2026-12-10).');
        }

        return $d;
    }

    /** "HH:MM" (00:00 – 24:00) -> "HH:MM:00" za bazu */
    public function vrijemeDana(string $polje, bool $obavezno = true): ?string
    {
        $v = $this->tekst($polje, 0, 5, $obavezno);
        if ($v === null) {
            return null;
        }
        if ($v !== '24:00' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) {
            return $this->greska($polje, 'Neispravno vrijeme (očekivano HH:MM, npr. 07:30).');
        }

        return $v . ':00';
    }

    /** @param list<string> $polja polja koja se ne smiju poslati */
    public function zabrani(array $polja, string $poruka = 'Ovo polje se ovdje ne može mijenjati.'): void
    {
        foreach ($polja as $polje) {
            if ($this->ima($polje)) {
                $this->greska($polje, $poruka);
            }
        }
    }

    /** @param list<string> $dopustena */
    public function samoPolja(array $dopustena): void
    {
        foreach (array_keys($this->podaci) as $polje) {
            if (!in_array($polje, $dopustena, true)) {
                $this->greska((string) $polje, 'Nepoznato polje.');
            }
        }
    }

    public function dodajGresku(string $polje, string $poruka): void
    {
        $this->greska($polje, $poruka);
    }

    public function imaGresaka(): bool
    {
        return $this->greske !== [];
    }

    /** @return array<string, string> */
    public function greske(): array
    {
        return $this->greske;
    }

    public function provjeri(): void
    {
        if ($this->greske !== []) {
            throw HttpException::validacija($this->greske);
        }
    }

    private function greska(string $polje, string $poruka): null
    {
        $this->greske[$polje] ??= $poruka;

        return null;
    }
}
