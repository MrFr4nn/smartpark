<?php

declare(strict_types=1);

namespace SmartPark\Core;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * Rad s bazom: jedna PDO veza, isključivo pripremljeni upiti s vezanim parametrima.
 * Emulacija pripremljenih upita je isključena, pa se isti imenovani parametar
 * ne smije pojaviti dvaput u istom upitu.
 */
final class Database
{
    private ?PDO $pdo = null;

    /** @param array<string, mixed> $postavke */
    public function __construct(private readonly array $postavke)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $this->postavke['host'],
                (int) $this->postavke['port'],
                $this->postavke['name'],
            );
            $this->pdo = new PDO($dsn, (string) $this->postavke['user'], (string) $this->postavke['password'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]);
            // NOW() u bazi mora odgovarati vremenu u PHP-u (Europe/Zagreb, uključujući ljetno vrijeme)
            $this->pdo->exec("SET time_zone = '" . date('P') . "'");
        }

        return $this->pdo;
    }

    /** @return list<array<string, mixed>> */
    public function svi(string $sql, array $parametri = []): array
    {
        return $this->pripremi($sql, $parametri)->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function jedan(string $sql, array $parametri = []): ?array
    {
        $red = $this->pripremi($sql, $parametri)->fetch();

        return $red === false ? null : $red;
    }

    public function vrijednost(string $sql, array $parametri = []): mixed
    {
        $v = $this->pripremi($sql, $parametri)->fetchColumn();

        return $v === false ? null : $v;
    }

    /** @return int broj promijenjenih redaka */
    public function izvrsi(string $sql, array $parametri = []): int
    {
        return $this->pripremi($sql, $parametri)->rowCount();
    }

    /** @return int ID novog retka */
    public function umetni(string $sql, array $parametri = []): int
    {
        $this->pripremi($sql, $parametri);

        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * Izvršava funkciju u transakciji; kod iznimke radi rollback i prosljeđuje je dalje.
     *
     * @template T
     * @param callable(): T $funkcija
     * @return T
     */
    public function transakcija(callable $funkcija): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $rezultat = $funkcija();
            $pdo->commit();

            return $rezultat;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function jeDuplikat(PDOException $e): bool
    {
        return ($e->errorInfo[1] ?? null) === 1062;
    }

    public static function jeStraniKljuc(PDOException $e): bool
    {
        return in_array($e->errorInfo[1] ?? null, [1451, 1452], true);
    }

    private function pripremi(string $sql, array $parametri): PDOStatement
    {
        $upit = $this->pdo()->prepare($sql);
        foreach ($parametri as $kljuc => $vrijednost) {
            $ime = is_int($kljuc) ? $kljuc + 1 : ':' . ltrim($kljuc, ':');
            [$vrijednost, $tip] = match (true) {
                is_int($vrijednost)  => [$vrijednost, PDO::PARAM_INT],
                is_bool($vrijednost) => [(int) $vrijednost, PDO::PARAM_INT],
                $vrijednost === null => [null, PDO::PARAM_NULL],
                default              => [(string) $vrijednost, PDO::PARAM_STR],
            };
            $upit->bindValue($ime, $vrijednost, $tip);
        }
        $upit->execute();

        return $upit;
    }
}
