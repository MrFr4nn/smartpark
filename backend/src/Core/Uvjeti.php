<?php

declare(strict_types=1);

namespace SmartPark\Core;

/**
 * Slaganje WHERE uvjeta s vezanim parametrima (bez umetanja korisničkog unosa u SQL).
 * Svaki parametar dobiva jedinstveno ime, jer se isti imenovani parametar ne smije ponoviti.
 */
final class Uvjeti
{
    /** @var list<string> */
    private array $uvjeti = [];

    /** @var array<string, mixed> */
    private array $parametri = [];

    private int $brojac = 0;

    /**
     * Dodaje uvjet u kojem se svaki "?" zamjenjuje jedinstvenim imenovanim parametrom.
     */
    public function dodaj(string $uvjet, mixed ...$vrijednosti): self
    {
        $i = 0;
        $uvjet = preg_replace_callback('/\?/', function () use (&$i, $vrijednosti): string {
            $ime = 'u' . ++$this->brojac;
            $this->parametri[$ime] = $vrijednosti[$i++];

            return ':' . $ime;
        }, $uvjet);
        $this->uvjeti[] = '(' . $uvjet . ')';

        return $this;
    }

    /** Uvjet LIKE '%pojam%' s ispravno zaštićenim znakovima % i _. */
    public static function like(string $pojam): string
    {
        return '%' . addcslashes($pojam, '%_\\') . '%';
    }

    public function sql(): string
    {
        return $this->uvjeti === [] ? '1 = 1' : implode(' AND ', $this->uvjeti);
    }

    /** @return array<string, mixed> */
    public function parametri(): array
    {
        return $this->parametri;
    }
}
