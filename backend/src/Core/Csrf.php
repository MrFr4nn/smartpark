<?php

declare(strict_types=1);

namespace SmartPark\Core;

/**
 * CSRF zaštita (synchronizer token): token se čuva u sesiji, a klijent ga šalje
 * u zaglavlju X-CSRF-Token uz svaki zahtjev koji mijenja podatke.
 */
final class Csrf
{
    public const ZAGLAVLJE = 'X-CSRF-Token';

    public static function token(): string
    {
        if (!isset($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf'];
    }

    public static function obnovi(): string
    {
        unset($_SESSION['csrf']);

        return self::token();
    }

    public static function provjeri(?string $poslani): void
    {
        $ocekivani = $_SESSION['csrf'] ?? null;
        if (!is_string($ocekivani) || $poslani === null || !hash_equals($ocekivani, $poslani)) {
            throw new HttpException(
                403,
                'CSRF',
                'Sigurnosni token (CSRF) nedostaje ili je istekao. Osvježite stranicu i pokušajte ponovno.',
            );
        }
    }

    public static function trebaProvjeru(string $metoda): bool
    {
        return in_array($metoda, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }
}
