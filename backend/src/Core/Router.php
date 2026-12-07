<?php

declare(strict_types=1);

namespace SmartPark\Core;

/** Jednostavan router: metoda + putanja s parametrima {id} i {datoteka}. */
final class Router
{
    /** @var list<array{metoda: string, regex: string, akcija: array{0: class-string, 1: string}}> */
    private array $rute = [];

    /** @param array{0: class-string, 1: string} $akcija */
    public function dodaj(string $metoda, string $uzorak, array $akcija): void
    {
        $regex = preg_replace_callback('#\{(\w+)\}#', static function (array $m): string {
            return match ($m[1]) {
                'datoteka' => '(?P<datoteka>[a-f0-9]{32}\.(?:jpg|png|webp))',
                default    => '(?P<' . $m[1] . '>[1-9][0-9]{0,9})',
            };
        }, $uzorak);

        $this->rute[] = ['metoda' => $metoda, 'regex' => '#^' . $regex . '$#', 'akcija' => $akcija];
    }

    /** @param array{0: class-string, 1: string} $akcija */
    public function get(string $uzorak, array $akcija): void
    {
        $this->dodaj('GET', $uzorak, $akcija);
    }

    /** @param array{0: class-string, 1: string} $akcija */
    public function post(string $uzorak, array $akcija): void
    {
        $this->dodaj('POST', $uzorak, $akcija);
    }

    /** @param array{0: class-string, 1: string} $akcija */
    public function put(string $uzorak, array $akcija): void
    {
        $this->dodaj('PUT', $uzorak, $akcija);
    }

    /** @param array{0: class-string, 1: string} $akcija */
    public function patch(string $uzorak, array $akcija): void
    {
        $this->dodaj('PATCH', $uzorak, $akcija);
    }

    /** @param array{0: class-string, 1: string} $akcija */
    public function delete(string $uzorak, array $akcija): void
    {
        $this->dodaj('DELETE', $uzorak, $akcija);
    }

    /**
     * @return array{0: array{0: class-string, 1: string}, 1: array<string, int|string>}
     */
    public function pronadi(string $metoda, string $putanja): array
    {
        $dopusteneMetode = [];
        foreach ($this->rute as $ruta) {
            if (!preg_match($ruta['regex'], $putanja, $m)) {
                continue;
            }
            if ($ruta['metoda'] !== $metoda) {
                $dopusteneMetode[] = $ruta['metoda'];
                continue;
            }

            $parametri = [];
            foreach ($m as $kljuc => $vrijednost) {
                if (is_string($kljuc)) {
                    $parametri[$kljuc] = ctype_digit($vrijednost) ? (int) $vrijednost : $vrijednost;
                }
            }

            return [$ruta['akcija'], $parametri];
        }

        if ($dopusteneMetode !== []) {
            throw new HttpException(405, 'METODA_NIJE_DOPUSTENA', 'Metoda nije dopuštena za ovu putanju.', [], [
                'Allow' => implode(', ', array_unique($dopusteneMetode)),
            ]);
        }

        throw HttpException::nijePronadeno('Tražena putanja ne postoji.');
    }
}
