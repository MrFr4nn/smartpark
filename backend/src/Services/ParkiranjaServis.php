<?php

declare(strict_types=1);

namespace SmartPark\Services;

use PDOException;
use SmartPark\Core\Database;
use SmartPark\Core\HttpException;
use SmartPark\Core\Validator;
use SmartPark\Core\Vrijeme;
use SmartPark\Repositories\KorisnikRepository;
use SmartPark\Repositories\ParkiralisteRepository;
use SmartPark\Repositories\ParkiranjeRepository;
use SmartPark\Repositories\RezervacijaRepository;

/** Evidencija ulaza i izlaza vozila te automatski obračun (radnik i administrator). */
final class ParkiranjaServis
{
    public function __construct(
        private readonly Database $db,
        private readonly ParkiranjeRepository $parkiranja,
        private readonly RezervacijaRepository $rezervacije,
        private readonly ParkiralisteRepository $parkiralista,
        private readonly KorisnikRepository $korisnici,
    ) {
    }

    /** "zg 1234-ab" -> "ZG1234AB"; null ako oznaka nije ispravna */
    public static function normalizirajRegistraciju(string $registracija): ?string
    {
        $r = mb_strtoupper(preg_replace('/[\s\-]+/u', '', $registracija) ?? '');

        return preg_match('/^[A-ZČĆĐŠŽ0-9]{2,15}$/u', $r) ? $r : null;
    }

    /**
     * Ulaz vozila. Sve provjere i upis su u jednoj transakciji.
     *
     * @param array<string, mixed> $radnik
     * @param array<string, mixed> $podaci
     * @return array<string, mixed> novo parkiranje
     */
    public function ulaz(array $radnik, array $podaci): array
    {
        $v = new Validator($podaci);
        $v->samoPolja(['rezervacija_id', 'mjesto_id', 'registracija', 'korisnik_id']);
        $rezervacijaId = $v->id('rezervacija_id', false);
        $mjestoId = $v->id('mjesto_id', false);
        $korisnikId = $v->id('korisnik_id', false);
        $registracijaUnos = $v->tekst('registracija', 2, 20);
        $registracija = $registracijaUnos === null ? null : self::normalizirajRegistraciju($registracijaUnos);
        if ($registracijaUnos !== null && $registracija === null) {
            $v->dodajGresku('registracija', 'Registracija smije sadržavati samo slova i brojeve (2–15 znakova).');
        }
        if ($rezervacijaId === null && $mjestoId === null && !$v->imaGresaka()) {
            $v->dodajGresku('mjesto_id', 'Pošaljite rezervacija_id ili mjesto_id.');
        }
        $v->provjeri();

        $sada = Vrijeme::sada();
        $id = $this->db->transakcija(function () use ($radnik, $rezervacijaId, $mjestoId, $korisnikId, $registracija, $sada): int {
            if ($rezervacijaId !== null) {
                $rez = $this->rezervacije->zakljucaj($rezervacijaId);
                if ($rez === null) {
                    throw HttpException::nijePronadeno('Rezervacija ne postoji.');
                }
                if ($rez['status'] !== 'aktivna') {
                    throw HttpException::validacija(['rezervacija_id' => 'Rezervacija nije aktivna (status: ' . $rez['status'] . ').']);
                }
                if ($sada < Vrijeme::izBaze($rez['pocetak'])->modify('-15 minutes') || $sada >= Vrijeme::izBaze($rez['kraj'])) {
                    throw HttpException::validacija(['rezervacija_id' => 'Ulaz je moguć od 15 minuta prije početka do kraja termina rezervacije.']);
                }
                if ($mjestoId !== null && $mjestoId !== (int) $rez['mjesto_id']) {
                    throw HttpException::validacija(['mjesto_id' => 'Rezervacija je za drugo mjesto.']);
                }
                $mjestoId = (int) $rez['mjesto_id'];
                $korisnikId = (int) $rez['korisnik_id'];
            }

            $mjesto = $this->parkiralista->mjesto($mjestoId);
            if ($mjesto === null || !(bool) $mjesto['aktivno']) {
                throw HttpException::nijePronadeno('Parkirno mjesto ne postoji.');
            }
            $p = $this->parkiralista->zakljucaj((int) $mjesto['parkiraliste_id']);
            if ($p === null || !(bool) $p['aktivno']) {
                throw HttpException::nijePronadeno('Parkiralište ne postoji.');
            }
            if (!RadnoVrijeme::otvorenoU($p['radi_od'], $p['radi_do'], $sada)) {
                throw HttpException::validacija(['mjesto_id' => 'Parkiralište je trenutno zatvoreno.']);
            }
            if ($korisnikId !== null && $rezervacijaId === null && $this->korisnici->nadji($korisnikId) === null) {
                throw HttpException::validacija(['korisnik_id' => 'Korisnik ne postoji.']);
            }

            if ($this->parkiranja->mjestoZauzeto($mjestoId)) {
                throw HttpException::sukob('MJESTO_ZAUZETO', 'Na tom mjestu je već evidentirano vozilo.');
            }
            if ($this->parkiranja->voziloNaParkiralistu($registracija)) {
                throw HttpException::sukob('SUKOB', 'Vozilo s tom registracijom već je evidentirano na parkiralištu.');
            }
            if ($rezervacijaId === null) {
                $tuda = $this->rezervacije->aktivnaUTijeku($mjestoId, $sada);
                if ($tuda !== null) {
                    throw HttpException::sukob('MJESTO_REZERVIRANO', 'Mjesto je rezervirano za drugog korisnika u ovom terminu.');
                }
            }

            $cjenik = $this->parkiralista->vazeciCjenik((int) $p['id'], $sada);
            if ($cjenik === null) {
                throw HttpException::sukob('NEMA_CJENIKA', 'Parkiralište nema važeći cjenik.');
            }

            try {
                $novi = $this->parkiranja->stvori([
                    'rezervacija_id'  => $rezervacijaId,
                    'korisnik_id'     => $korisnikId,
                    'mjesto_id'       => $mjestoId,
                    'registracija'    => $registracija,
                    'ulaz'            => $sada,
                    'cijena_po_satu'  => $cjenik['cijena_po_satu'],
                    'dnevni_maksimum' => $cjenik['dnevni_maksimum'],
                    'evidentirao_id'  => (int) $radnik['id'],
                ]);
            } catch (PDOException $e) {
                // jedinstveni indeks uq_zauzeto_mjesto: dvostruki ulaz na isto mjesto
                if (Database::jeDuplikat($e)) {
                    throw HttpException::sukob('MJESTO_ZAUZETO', 'Na tom mjestu je već evidentirano vozilo.');
                }
                throw $e;
            }
            if ($rezervacijaId !== null) {
                $this->rezervacije->postaviStatus($rezervacijaId, 'iskoristena');
            }

            return $novi;
        });

        return $this->parkiranja->nadji($id);
    }

    /**
     * Izlaz vozila i obračun (u transakciji, sa zaključanim zapisom parkiranja).
     *
     * @return array<string, mixed>
     */
    public function izlaz(int $id): array
    {
        $this->db->transakcija(function () use ($id): void {
            $p = $this->parkiranja->zakljucaj($id);
            if ($p === null) {
                throw HttpException::nijePronadeno('Parkiranje ne postoji.');
            }
            if ($p['izlaz'] !== null) {
                throw HttpException::sukob('VEC_EVIDENTIRAN_IZLAZ', 'Izlaz je već evidentiran.');
            }
            $sada = Vrijeme::sada();
            $minute = max(0, intdiv($sada->getTimestamp() - Vrijeme::izBaze($p['ulaz'])->getTimestamp(), 60));
            $iznos = Obracun::izracunaj(
                $minute,
                (float) $p['cijena_po_satu'],
                $p['dnevni_maksimum'] === null ? null : (float) $p['dnevni_maksimum'],
            );
            $this->parkiranja->zabiljeziIzlaz($id, $sada, $iznos);
        });

        return $this->parkiranja->nadji($id);
    }
}
