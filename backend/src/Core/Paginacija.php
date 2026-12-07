<?php

declare(strict_types=1);

namespace SmartPark\Core;

/** Straničenje popisa: ?stranica=1&po_stranici=10 (najviše 100). */
final class Paginacija
{
    public const NAJVISE = 100;

    public function __construct(public readonly int $stranica, public readonly int $poStranici)
    {
    }

    public static function izZahtjeva(Request $zahtjev, int $zadano = 10): self
    {
        $v = new Validator($zahtjev->query, true);
        $stranica = $v->cijeli('stranica', 1, 1000000, false) ?? 1;
        $poStranici = $v->cijeli('po_stranici', 1, self::NAJVISE, false) ?? $zadano;
        $v->provjeri();

        return new self($stranica, $poStranici);
    }

    public function offset(): int
    {
        return ($this->stranica - 1) * $this->poStranici;
    }

    /** @return array{stranica: int, po_stranici: int, ukupno: int, ukupno_stranica: int} */
    public function meta(int $ukupno): array
    {
        return [
            'stranica'        => $this->stranica,
            'po_stranici'     => $this->poStranici,
            'ukupno'          => $ukupno,
            'ukupno_stranica' => max(1, (int) ceil($ukupno / $this->poStranici)),
        ];
    }
}
