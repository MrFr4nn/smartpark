<?php

declare(strict_types=1);

namespace SmartPark\Prikaz;

use SmartPark\Core\Vrijeme;
use SmartPark\Services\Obracun;
use SmartPark\Services\RadnoVrijeme;

/**
 * Prikaz: pretvara retke iz baze u JSON oblik opisan u docs/api.md.
 * Ovdje se određuje što API otkriva (npr. lozinka_hash se nikad ne vraća).
 */
final class Prikaz
{
    private static function broj(mixed $v): ?float
    {
        return $v === null ? null : round((float) $v, 2);
    }

    private static function koordinata(mixed $v): ?float
    {
        return $v === null ? null : (float) $v;
    }

    /** @param array<string, mixed> $r */
    public static function korisnik(array $r): array
    {
        return [
            'id'       => (int) $r['id'],
            'ime'      => $r['ime'],
            'prezime'  => $r['prezime'],
            'email'    => $r['email'],
            'uloga'    => $r['uloga'],
            'aktivan'  => (bool) $r['aktivan'],
            'stvoreno' => Vrijeme::iso($r['stvoreno']),
        ];
    }

    /** Skraćeni prikaz osobe uz rezervacije, parkiranja i dnevnik. */
    public static function osoba(mixed $id, mixed $ime, mixed $prezime): ?array
    {
        if ($id === null) {
            return null;
        }

        return ['id' => (int) $id, 'ime' => $ime, 'prezime' => $prezime];
    }

    /** @param array<string, mixed> $r */
    public static function parkiraliste(array $r): array
    {
        return [
            'id'                => (int) $r['id'],
            'naziv'             => $r['naziv'],
            'adresa'            => $r['adresa'],
            'grad'              => $r['grad'],
            'geografska_sirina' => self::koordinata($r['geografska_sirina']),
            'geografska_duzina' => self::koordinata($r['geografska_duzina']),
            'radi_od'           => Vrijeme::satMinuta($r['radi_od']),
            'radi_do'           => Vrijeme::satMinuta($r['radi_do']),
            'otvoreno_sada'     => (bool) $r['aktivno'] && RadnoVrijeme::otvorenoU($r['radi_od'], $r['radi_do'], Vrijeme::sada()),
            'broj_mjesta'       => (int) $r['broj_mjesta'],
            'slobodno_mjesta'   => (int) $r['slobodno_mjesta'],
            'cijena_po_satu'    => self::broj($r['cijena_po_satu']),
            'dnevni_maksimum'   => self::broj($r['dnevni_maksimum']),
            'aktivno'           => (bool) $r['aktivno'],
        ];
    }

    /** @param array<string, mixed> $r */
    public static function mjesto(array $r): array
    {
        $stanje = match (true) {
            !(bool) $r['aktivno']             => 'neaktivno',
            (bool) ($r['zauzeto'] ?? false)     => 'zauzeto',
            (bool) ($r['rezervirano'] ?? false) => 'rezervirano',
            default                            => 'slobodno',
        };

        return [
            'id'     => (int) $r['id'],
            'oznaka' => $r['oznaka'],
            'tip'    => $r['tip'],
            'aktivno' => (bool) $r['aktivno'],
            'stanje' => $stanje,
        ];
    }

    /** @param array<string, mixed> $r */
    public static function cjenik(array $r): array
    {
        $sada = Vrijeme::zaBazu(Vrijeme::sada());

        return [
            'id'              => (int) $r['id'],
            'cijena_po_satu'  => self::broj($r['cijena_po_satu']),
            'dnevni_maksimum' => self::broj($r['dnevni_maksimum']),
            'vrijedi_od'      => Vrijeme::iso($r['vrijedi_od']),
            'vrijedi_do'      => Vrijeme::iso($r['vrijedi_do']),
            'vazeci'          => $r['vrijedi_od'] <= $sada && ($r['vrijedi_do'] === null || $r['vrijedi_do'] > $sada),
        ];
    }

    /**
     * @param array<string, mixed> $r
     * @param bool $mozeOtkazati izračunava pozivatelj (ovisi o tome tko gleda)
     */
    public static function rezervacija(array $r, bool $mozeOtkazati): array
    {
        $procjena = null;
        if ($r['cijena_po_satu'] !== null) {
            $minute = intdiv(Vrijeme::izBaze($r['kraj'])->getTimestamp() - Vrijeme::izBaze($r['pocetak'])->getTimestamp(), 60);
            $procjena = Obracun::izracunaj(
                $minute,
                (float) $r['cijena_po_satu'],
                $r['dnevni_maksimum'] === null ? null : (float) $r['dnevni_maksimum'],
            );
        }

        return [
            'id'                  => (int) $r['id'],
            'korisnik'            => self::osoba($r['korisnik_id'], $r['korisnik_ime'], $r['korisnik_prezime']),
            'parkiraliste'        => ['id' => (int) $r['parkiraliste_id'], 'naziv' => $r['parkiraliste_naziv']],
            'mjesto'              => ['id' => (int) $r['mjesto_id'], 'oznaka' => $r['mjesto_oznaka'], 'tip' => $r['mjesto_tip']],
            'pocetak'             => Vrijeme::iso($r['pocetak']),
            'kraj'                => Vrijeme::iso($r['kraj']),
            'status'              => $r['status'],
            'procijenjena_cijena' => $procjena,
            'moze_se_otkazati'    => $mozeOtkazati,
            'stvoreno'            => Vrijeme::iso($r['stvoreno']),
        ];
    }

    /** @param array<string, mixed> $r */
    public static function parkiranje(array $r): array
    {
        $ulaz = Vrijeme::izBaze($r['ulaz']);
        $kraj = $r['izlaz'] === null ? Vrijeme::sada() : Vrijeme::izBaze($r['izlaz']);
        $minute = max(0, intdiv($kraj->getTimestamp() - $ulaz->getTimestamp(), 60));
        $max = $r['dnevni_maksimum'] === null ? null : (float) $r['dnevni_maksimum'];

        return [
            'id'              => (int) $r['id'],
            'rezervacija_id'  => $r['rezervacija_id'] === null ? null : (int) $r['rezervacija_id'],
            'korisnik'        => self::osoba($r['korisnik_id'], $r['korisnik_ime'], $r['korisnik_prezime']),
            'parkiraliste'    => ['id' => (int) $r['parkiraliste_id'], 'naziv' => $r['parkiraliste_naziv']],
            'mjesto'          => ['id' => (int) $r['mjesto_id'], 'oznaka' => $r['mjesto_oznaka']],
            'registracija'    => $r['registracija'],
            'ulaz'            => Vrijeme::iso($r['ulaz']),
            'izlaz'           => Vrijeme::iso($r['izlaz']),
            'trajanje_min'    => $minute,
            'cijena_po_satu'  => self::broj($r['cijena_po_satu']),
            'dnevni_maksimum' => self::broj($r['dnevni_maksimum']),
            'iznos'           => self::broj($r['iznos']),
            'trenutni_iznos'  => $r['izlaz'] === null ? Obracun::izracunaj($minute, (float) $r['cijena_po_satu'], $max) : null,
            'evidentirao'     => self::osoba($r['evidentirao_id'], $r['evidentirao_ime'], $r['evidentirao_prezime']),
        ];
    }

    /** @param array<string, mixed> $r javni prikaz obavijesti */
    public static function obavijest(array $r): array
    {
        return [
            'id'           => (int) $r['id'],
            'naslov'       => $r['naslov'],
            'sazetak'      => $r['sazetak'],
            'sadrzaj'      => $r['sadrzaj'],
            'kategorija'   => ['id' => (int) $r['kategorija_id'], 'naziv' => $r['kategorija_naziv']],
            'autor'        => $r['autor'],
            'parkiraliste' => $r['parkiraliste_id'] === null
                ? null
                : ['id' => (int) $r['parkiraliste_id'], 'naziv' => $r['parkiraliste_naziv']],
            'objavljeno'   => Vrijeme::iso($r['objavljeno']),
            'azurirano'    => Vrijeme::iso($r['azurirano']),
            'slika_url'    => $r['naziv_datoteke'] === null ? null : '/api/v1/slike/' . $r['naziv_datoteke'],
        ];
    }

    /** @param array<string, mixed> $r CMS prikaz obavijesti */
    public static function obavijestCms(array $r): array
    {
        return self::obavijest($r) + [
            'status'          => $r['status'],
            'autor_id'        => (int) $r['autor_id'],
            'kategorija_id'   => (int) $r['kategorija_id'],
            'parkiraliste_id' => $r['parkiraliste_id'] === null ? null : (int) $r['parkiraliste_id'],
            'stvoreno'        => Vrijeme::iso($r['stvoreno']),
        ];
    }

    /** @param array<string, mixed> $r */
    public static function kategorija(array $r, bool $admin): array
    {
        $k = [
            'id'               => (int) $r['id'],
            'naziv'            => $r['naziv'],
            'broj_objavljenih' => (int) $r['broj_objavljenih'],
        ];
        if ($admin) {
            $k['broj_obavijesti'] = (int) $r['broj_obavijesti'];
        }

        return $k;
    }

    /** @param array<string, mixed> $r */
    public static function dnevnik(array $r): array
    {
        return [
            'id'         => (int) $r['id'],
            'korisnik'   => self::osoba($r['korisnik_id'], $r['korisnik_ime'], $r['korisnik_prezime']),
            'radnja'     => $r['radnja'],
            'entitet'    => $r['entitet'],
            'entitet_id' => $r['entitet_id'] === null ? null : (int) $r['entitet_id'],
            'stvoreno'   => Vrijeme::iso($r['stvoreno']),
        ];
    }
}
