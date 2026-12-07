<?php

declare(strict_types=1);

namespace SmartPark\External;

use RuntimeException;

/** Vanjski servis ne odgovara, vraća grešku ili odgovor nema očekivanu strukturu. */
final class VanjskiServisIznimka extends RuntimeException
{
    public const NEDOSTUPAN = 'nedostupan';
    public const NEISPRAVAN_ODGOVOR = 'neispravan_odgovor';
    public const NIJE_PRONADENO = 'nije_pronadeno';

    public function __construct(public readonly string $razlog, string $detalji)
    {
        parent::__construct($detalji);
    }
}
