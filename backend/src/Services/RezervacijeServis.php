<?php

declare(strict_types=1);

namespace SmartPark\Services;

use DateTimeImmutable;
use SmartPark\Core\Auth;
use SmartPark\Core\Database;
use SmartPark\Core\HttpException;
use SmartPark\Core\Validator;
use SmartPark\Core\Vrijeme;
use SmartPark\Repositories\ParkiralisteRepository;
use SmartPark\Repositories\RezervacijaRepository;

/**
 * Rezervacije. Shema baze sama ne sprječava preklapanje termina, pa se rezervacija
 * stvara u transakciji u kojoj je redak parkirališta zaključan (SELECT ... FOR UPDATE):
 * dva istodobna zahtjeva za isto parkiralište izvode se jedan za drugim.
 */
final class RezervacijeServis
{
    public const STATUSI = ['aktivna', 'otkazana', 'iskoristena', 'istekla'];
    public const NAJKRACE_MINUTA = 30;
    public const NAJDULJE_SATI = 24;
    public const NAJVISE_DANA_UNAPRIJED = 30;

    public function __construct(
        private readonly Database $db,
        private readonly RezervacijaRepository $rezervacije,
        private readonly ParkiralisteRepository $parkiralista,
        private readonly JsonSchemaProvjera $schema,
        private readonly Dnevnik $dnevnik,
    ) {
    }

    /**
     * @param array<string, mixed> $korisnik
     * @param array<string, mixed> $podaci
     * @return array<string, mixed> nova rezervacija
     */
    public function stvori(array $korisnik, array $podaci): array
    {
        // 1. struktura i tipovi prema JSON Schemi (backend/schemas/rezervacija.schema.json)
        $this->schema->provjeri('rezervacija', $podaci);

        // 2. značenje vrijednosti
        $v = new Validator($podaci);
        $parkiralisteId = $v->id('parkiraliste_id');
        $mjestoId = $v->id('mjesto_id', false);
        $tip = $v->izbor('tip', ParkiralistaServis::TIPOVI, false);
        $pocetak = $v->datumVrijeme('pocetak');
        $kraj = $v->datumVrijeme('kraj');
        $v->provjeri();
        $this->provjeriTermin($pocetak, $kraj);

        $id = $this->db->transakcija(function () use ($korisnik, $parkiralisteId, $mjestoId, $tip, $pocetak, $kraj): int {
            $p = $this->parkiralista->zakljucaj($parkiralisteId);
            if ($p === null || !(bool) $p['aktivno']) {
                throw HttpException::nijePronadeno('Parkiralište ne postoji.');
            }
            if (!RadnoVrijeme::pokrivaTermin($p['radi_od'], $p['radi_do'], $pocetak, $kraj)) {
                throw HttpException::validacija(['pocetak' => sprintf(
                    'Termin je izvan radnog vremena parkirališta (%s – %s).',
                    Vrijeme::satMinuta($p['radi_od']),
                    Vrijeme::satMinuta($p['radi_do']),
                )]);
            }

            // korisnik ne može imati dvije rezervacije u istom terminu
            if ($this->rezervacije->korisnikImaPreklapanje((int) $korisnik['id'], $pocetak, $kraj)) {
                throw HttpException::sukob('PREKLAPANJE', 'Već imate aktivnu rezervaciju koja se preklapa s tim terminom.');
            }

            $slobodna = ParkiralistaServis::slobodnaMjestaIz($this->parkiralista, $parkiralisteId, $pocetak, $kraj, null);
            if ($mjestoId !== null) {
                $mjesto = $this->parkiralista->mjesto($mjestoId);
                if ($mjesto === null || (int) $mjesto['parkiraliste_id'] !== $parkiralisteId || !(bool) $mjesto['aktivno']) {
                    throw HttpException::nijePronadeno('Parkirno mjesto ne postoji na tom parkiralištu.');
                }
                if ($tip !== null && $mjesto['tip'] !== $tip) {
                    throw HttpException::validacija(['tip' => 'Odabrano mjesto nije tog tipa.']);
                }
                if (!in_array($mjestoId, array_map('intval', array_column($slobodna, 'id')), true)) {
                    throw HttpException::sukob('PREKLAPANJE', 'Odabrano mjesto je u tom terminu već rezervirano ili zauzeto.');
                }
            } else {
                // bez odabranog mjesta: prvo slobodno mjesto traženog tipa (zadano standardno)
                $trazeniTip = $tip ?? 'standardno';
                $kandidati = array_values(array_filter($slobodna, static fn (array $m): bool => $m['tip'] === $trazeniTip));
                if ($kandidati === []) {
                    throw HttpException::sukob('NEMA_SLOBODNOG_MJESTA', 'U tom terminu nema slobodnog mjesta traženog tipa.');
                }
                $mjestoId = (int) $kandidati[0]['id'];
            }

            return $this->rezervacije->stvori((int) $korisnik['id'], $mjestoId, $pocetak, $kraj);
        });

        return $this->rezervacije->nadji($id);
    }

    private function provjeriTermin(DateTimeImmutable $pocetak, DateTimeImmutable $kraj): void
    {
        $sada = Vrijeme::sada();
        $greske = [];
        if ($pocetak <= $sada) {
            $greske['pocetak'] = 'Početak rezervacije mora biti u budućnosti.';
        } elseif ($pocetak > $sada->modify('+' . self::NAJVISE_DANA_UNAPRIJED . ' days')) {
            $greske['pocetak'] = sprintf('Rezervirati se može najviše %d dana unaprijed.', self::NAJVISE_DANA_UNAPRIJED);
        }
        $minute = intdiv($kraj->getTimestamp() - $pocetak->getTimestamp(), 60);
        if ($kraj <= $pocetak) {
            $greske['kraj'] = 'Kraj mora biti nakon početka.';
        } elseif ($minute < self::NAJKRACE_MINUTA) {
            $greske['kraj'] = sprintf('Rezervacija mora trajati najmanje %d minuta.', self::NAJKRACE_MINUTA);
        } elseif ($minute > self::NAJDULJE_SATI * 60) {
            $greske['kraj'] = sprintf('Rezervacija smije trajati najviše %d sata.', self::NAJDULJE_SATI);
        }
        if ($greske !== []) {
            throw HttpException::validacija($greske);
        }
    }

    /**
     * @param array<string, mixed> $korisnik tko gleda
     * @param array<string, mixed> $r rezervacija
     */
    public static function mozeOtkazati(array $korisnik, array $r): bool
    {
        if ($r['status'] !== 'aktivna') {
            return false;
        }
        if ($korisnik['uloga'] === Auth::ADMIN) {
            return true;
        }

        return (int) $r['korisnik_id'] === (int) $korisnik['id'] && Vrijeme::izBaze($r['pocetak']) > Vrijeme::sada();
    }

    /** @param array<string, mixed> $korisnik */
    public static function smijeVidjeti(array $korisnik, array $r): bool
    {
        return in_array($korisnik['uloga'], [Auth::RADNIK, Auth::ADMIN], true)
            || (int) $r['korisnik_id'] === (int) $korisnik['id'];
    }

    /**
     * @param array<string, mixed> $korisnik
     * @return array<string, mixed>
     */
    public function otkazi(array $korisnik, int $id): array
    {
        $this->rezervacije->oznaciIstekle();
        $this->db->transakcija(function () use ($korisnik, $id): void {
            $r = $this->rezervacije->zakljucaj($id);
            if ($r === null || !self::smijeVidjeti($korisnik, $r)) {
                throw HttpException::nijePronadeno('Rezervacija ne postoji.');
            }
            $jeAdmin = $korisnik['uloga'] === Auth::ADMIN;
            if (!$jeAdmin && (int) $r['korisnik_id'] !== (int) $korisnik['id']) {
                throw HttpException::zabranjeno('Rezervaciju može otkazati samo njezin vlasnik ili administrator.');
            }
            if (!self::mozeOtkazati($korisnik, $r)) {
                throw HttpException::sukob('NIJE_MOGUCE_OTKAZATI', $r['status'] !== 'aktivna'
                    ? 'Rezervacija nije aktivna.'
                    : 'Rezervacija je već započela i ne može se otkazati.');
            }
            $this->rezervacije->postaviStatus($id, 'otkazana');
            if ($jeAdmin && (int) $r['korisnik_id'] !== (int) $korisnik['id']) {
                $this->dnevnik->zapisi($korisnik, 'otkazivanje', 'rezervacija', $id);
            }
        });

        return $this->rezervacije->nadji($id);
    }
}
