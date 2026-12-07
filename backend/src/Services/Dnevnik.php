<?php

declare(strict_types=1);

namespace SmartPark\Services;

use SmartPark\Repositories\DnevnikRepository;

/** Dnevnik važnih administratorskih radnji (tko je, što i nad kojim zapisom napravio). */
final class Dnevnik
{
    public function __construct(private readonly DnevnikRepository $repo)
    {
    }

    /** @param array<string, mixed> $korisnik prijavljeni korisnik koji izvodi radnju */
    public function zapisi(array $korisnik, string $radnja, string $entitet, ?int $entitetId = null): void
    {
        $this->repo->zapisi((int) $korisnik['id'], $radnja, $entitet, $entitetId);
    }
}
