<?php

declare(strict_types=1);

namespace SmartPark\Core;

/** PHP sesija u kolačiću (HttpOnly, SameSite=Lax, Secure na HTTPS-u). */
final class Session
{
    public const IME = 'SMARTPARK_SID';
    private const NEAKTIVNOST_SEKUNDI = 7200;

    public static function pokreni(bool $https): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string) self::NEAKTIVNOST_SEKUNDI);
        session_name(self::IME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $zadnja = $_SESSION['zadnja_aktivnost'] ?? null;
        if (is_int($zadnja) && time() - $zadnja > self::NEAKTIVNOST_SEKUNDI) {
            // istekla sesija: brišu se svi podaci, uključujući prijavu
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['zadnja_aktivnost'] = time();
    }

    /** Novi ID sesije (nakon prijave, promjene lozinke ili gubitka prava). */
    public static function obnovi(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /** Sigurno završavanje sesije: podaci, kolačić i datoteka sesije. */
    public static function unisti(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION = [];
        $p = session_get_cookie_params();
        setcookie(self::IME, '', [
            'expires'  => time() - 3600,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?: 'Lax',
        ]);
        session_destroy();
    }
}
