<?php

declare(strict_types=1);

namespace SmartPark\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SmartPark\Core\HttpException;
use SmartPark\Core\Validator;
use SmartPark\Services\ParkiranjaServis;

final class ValidatorTest extends TestCase
{
    public function testValjanaRegistracija(): void
    {
        $v = new Validator(['ime' => '  Iva ', 'prezime' => 'Ivić', 'email' => 'IVA@Example.test', 'lozinka' => 'TajnaLozinka1']);
        self::assertSame('Iva', $v->tekst('ime', 1, 60));
        self::assertSame('iva@example.test', $v->email('email'));
        self::assertSame('TajnaLozinka1', $v->lozinka('lozinka'));
        $v->provjeri();
        self::assertFalse($v->imaGresaka());
    }

    public function testNevaljaniPodaciSkupljajuSveGreske(): void
    {
        $v = new Validator(['ime' => '', 'email' => 'nije-email', 'lozinka' => 'kratka', 'broj' => '5']);
        $v->tekst('ime', 1, 60);
        $v->email('email');
        $v->lozinka('lozinka');
        $v->cijeli('broj');
        $v->tekst('prezime', 1, 60);

        try {
            $v->provjeri();
            self::fail('Očekivana je greška validacije.');
        } catch (HttpException $e) {
            self::assertSame(400, $e->status);
            self::assertSame('VALIDACIJA', $e->kod);
            self::assertSame(['ime', 'email', 'lozinka', 'broj', 'prezime'], array_keys($e->polja));
        }
    }

    public function testLozinkaDuljaOd72BajtaNijeDopustena(): void
    {
        $v = new Validator(['lozinka' => str_repeat('š', 37)]); // 74 bajta
        $v->lozinka('lozinka');
        self::assertArrayHasKey('lozinka', $v->greske());
    }

    public function testParametriUpitaStizuKaoTekst(): void
    {
        $v = new Validator(['stranica' => '2', 'aktivan' => '0', 'od' => '2026-12-01'], true);
        self::assertSame(2, $v->cijeli('stranica', 1));
        self::assertFalse($v->logicki('aktivan'));
        self::assertSame('2026-12-01', $v->datum('od')?->format('Y-m-d'));
        self::assertFalse($v->imaGresaka());
    }

    public function testNepostojeciDatumJeNeispravan(): void
    {
        $v = new Validator(['pocetak' => '2026-02-30T10:00', 'kraj' => '2026-12-10 25:00']);
        $v->datumVrijeme('pocetak');
        $v->datumVrijeme('kraj');
        self::assertSame(['pocetak', 'kraj'], array_keys($v->greske()));
    }

    public function testVrijemeDana(): void
    {
        $v = new Validator(['a' => '07:30', 'b' => '24:00', 'c' => '24:30', 'd' => '7:30']);
        self::assertSame('07:30:00', $v->vrijemeDana('a'));
        self::assertSame('24:00:00', $v->vrijemeDana('b'));
        $v->vrijemeDana('c');
        $v->vrijemeDana('d');
        self::assertSame(['c', 'd'], array_keys($v->greske()));
    }

    public function testIznosSNajviseDvijeDecimale(): void
    {
        $v = new Validator(['a' => 1.5, 'b' => 2, 'c' => 1.234, 'd' => -1]);
        self::assertSame(1.5, $v->iznos('a', 0, 100));
        self::assertSame(2.0, $v->iznos('b', 0, 100));
        $v->iznos('c', 0, 100);
        $v->iznos('d', 0, 100);
        self::assertSame(['c', 'd'], array_keys($v->greske()));
    }

    public function testZabranjenaPolja(): void
    {
        $v = new Validator(['ime' => 'Karlo', 'uloga' => 'administrator']);
        $v->zabrani(['uloga', 'aktivan']);
        self::assertSame(['uloga'], array_keys($v->greske()));
    }

    public function testRegistracijaVozila(): void
    {
        self::assertSame('ZG1234AB', ParkiranjaServis::normalizirajRegistraciju('zg 1234-ab'));
        self::assertSame('ČK123AB', ParkiranjaServis::normalizirajRegistraciju('čk 123 ab'));
        self::assertNull(ParkiranjaServis::normalizirajRegistraciju('ZG<script>'));
        self::assertNull(ParkiranjaServis::normalizirajRegistraciju('Z'));
    }
}
