<?php

declare(strict_types=1);

namespace SmartPark\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SmartPark\Core\HttpException;
use SmartPark\Services\JsonSchemaProvjera;

final class JsonSchemaTest extends TestCase
{
    private JsonSchemaProvjera $schema;

    protected function setUp(): void
    {
        $this->schema = new JsonSchemaProvjera(__DIR__ . '/../../schemas');
    }

    /** @return array<string, mixed> */
    private static function primjer(string $datoteka): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../schema/' . $datoteka), true);
    }

    public function testValjanaRezervacija(): void
    {
        self::assertSame([], $this->schema->greske('rezervacija', self::primjer('rezervacija-valjana.json')));
    }

    public function testNevaljanaRezervacija(): void
    {
        $greske = $this->schema->greske('rezervacija', self::primjer('rezervacija-nevaljana.json'));

        self::assertSame('Polje je obavezno.', $greske['kraj']);
        self::assertArrayHasKey('parkiraliste_id', $greske); // "1" umjesto broja
        self::assertArrayHasKey('mjesto_id', $greske);       // 0 < minimum
        self::assertArrayHasKey('tip', $greske);             // nije u enumu
        self::assertArrayHasKey('pocetak', $greske);         // pogrešan format
        self::assertSame('Nepoznato polje.', $greske['uloga']);
    }

    public function testPrazanObjekt(): void
    {
        $greske = $this->schema->greske('rezervacija', []);
        self::assertSame(['parkiraliste_id', 'pocetak', 'kraj'], array_keys($greske));
    }

    public function testProvjeriBaca400(): void
    {
        $this->expectException(HttpException::class);
        $this->schema->provjeri('registracija', ['ime' => 'Iva', 'email' => 'iva@example.test']);
    }

    public function testRegistracijaDopustaDodatnaPolja(): void
    {
        $podaci = ['ime' => 'Iva', 'prezime' => 'Ivić', 'email' => 'iva@example.test', 'lozinka' => 'TajnaLozinka1', 'uloga' => 'administrator'];
        self::assertSame([], $this->schema->greske('registracija', $podaci));
    }
}
