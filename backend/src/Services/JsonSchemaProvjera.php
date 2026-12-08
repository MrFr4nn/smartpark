<?php

declare(strict_types=1);

namespace SmartPark\Services;

use JsonException;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;
use SmartPark\Core\HttpException;

/**
 * Provjera ulaznih podataka prema JSON Schemi (backend/schemas/*.schema.json).
 * Koristi biblioteku opis/json-schema; greške se pretvaraju u poruke po poljima.
 */
final class JsonSchemaProvjera
{
    private readonly Validator $validator;

    public function __construct(private readonly string $mapa)
    {
        $this->validator = new Validator();
        $this->validator->setMaxErrors(20);
        $this->validator->setStopAtFirstError(false); // sve greške odjednom
    }

    /**
     * Provjerava podatke i vraća greške po poljima (prazan niz ako su podaci valjani).
     *
     * @return array<string, string>
     */
    public function greske(string $shema, mixed $podaci): array
    {
        $datoteka = $this->mapa . '/' . $shema . '.schema.json';
        try {
            $definicija = json_decode((string) file_get_contents($datoteka), false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new \RuntimeException('Neispravna JSON Schema: ' . $shema, 0, $e);
        }

        // Shema očekuje JSON objekt (stdClass), a ne PHP asocijativni niz
        $podaci = json_decode(json_encode($podaci === [] ? new \stdClass() : $podaci, JSON_THROW_ON_ERROR));
        $rezultat = $this->validator->validate($podaci, $definicija);
        if ($rezultat->isValid()) {
            return [];
        }

        $greske = [];
        $this->skupi($rezultat->error(), $greske);

        return $greske === [] ? ['_' => 'Podaci ne odgovaraju shemi.'] : $greske;
    }

    /** Baca 400 VALIDACIJA ako podaci ne odgovaraju shemi. */
    public function provjeri(string $shema, mixed $podaci): void
    {
        $greske = $this->greske($shema, $podaci);
        if ($greske !== []) {
            throw HttpException::validacija($greske);
        }
    }

    /** @param array<string, string> $greske */
    private function skupi(?ValidationError $greska, array &$greske): void
    {
        if ($greska === null) {
            return;
        }
        $podgreske = $greska->subErrors();
        if ($podgreske !== []) {
            foreach ($podgreske as $podgreska) {
                $this->skupi($podgreska, $greske);
            }

            return;
        }

        $putanja = $greska->data()->fullPath();
        $polje = $putanja === [] ? '_' : implode('.', $putanja);
        $args = $greska->args();

        switch ($greska->keyword()) {
            case 'required':
                foreach ((array) ($args['missing'] ?? []) as $nedostaje) {
                    $greske[$polje === '_' ? (string) $nedostaje : $polje . '.' . $nedostaje] ??= 'Polje je obavezno.';
                }
                return;
            case 'additionalProperties':
                foreach ((array) ($args['properties'] ?? []) as $visak) {
                    $greske[$polje === '_' ? (string) $visak : $polje . '.' . $visak] ??= 'Nepoznato polje.';
                }
                return;
        }

        $greske[$polje] ??= match ($greska->keyword()) {
            'type'                 => 'Neispravan tip podatka (očekivano: ' . implode(' ili ', (array) ($args['expected'] ?? [])) . ').',
            'enum', 'const'        => 'Nedopuštena vrijednost.',
            'format'               => ($args['format'] ?? '') === 'email' ? 'Neispravna e-mail adresa.' : 'Neispravan format.',
            'pattern'              => 'Neispravan format.',
            'minimum'              => 'Vrijednost mora biti najmanje ' . ($args['min'] ?? '') . '.',
            'exclusiveMinimum'     => 'Vrijednost mora biti veća od ' . ($args['min'] ?? '') . '.',
            'maximum'              => 'Vrijednost smije biti najviše ' . ($args['max'] ?? '') . '.',
            'minLength'            => 'Mora imati najmanje ' . ($args['min'] ?? '') . ' znakova.',
            'maxLength'            => 'Smije imati najviše ' . ($args['max'] ?? '') . ' znakova.',
            default                => 'Neispravna vrijednost.',
        };
    }
}
