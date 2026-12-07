<?php

declare(strict_types=1);

namespace SmartPark\Services;

use DateTimeImmutable;
use PDOException;
use SmartPark\Core\Database;
use SmartPark\Core\HttpException;
use SmartPark\Core\Request;
use SmartPark\Core\Validator;
use SmartPark\Core\Vrijeme;
use SmartPark\Repositories\ParkiralisteRepository;

/** Parkirališta, mjesta, cjenici i dostupnost. */
final class ParkiralistaServis
{
    public const TIPOVI = ['standardno', 'invalidsko', 'elektricno'];

    /** Mjesto na kojem je vozilo smatra se nedostupnim za termine koji počinju unutar ovoliko minuta. */
    public const ZAUZETO_BLOKIRA_MINUTA = 60;

    public function __construct(
        private readonly Database $db,
        private readonly ParkiralisteRepository $repo,
        private readonly GeokodiranjeServis $geokodiranje,
        private readonly Dnevnik $dnevnik,
    ) {
    }

    /** @return array<string, mixed> parkiralište (deaktivirano vidi samo administrator) */
    public function dohvati(int $id, bool $admin): array
    {
        $p = $this->repo->nadji($id);
        if ($p === null || (!$admin && !(bool) $p['aktivno'])) {
            throw HttpException::nijePronadeno('Parkiralište ne postoji.');
        }

        return $p;
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function popis(Request $zahtjev, bool $admin, int $limit, int $offset): array
    {
        $v = new Validator($zahtjev->query, true);
        $filtri = [
            'pretraga' => $v->tekst('pretraga', 0, 100, false),
            'grad'     => $v->tekst('grad', 0, 80, false),
            'tip'      => $v->izbor('tip', self::TIPOVI, false),
            'otvoreno' => $v->logicki('otvoreno', false) ?? false,
            'slobodno' => $v->logicki('slobodno', false) ?? false,
            'sva'      => ($v->logicki('sva', false) ?? false) && $admin,
        ];
        $v->provjeri();

        return $this->repo->popis($filtri, $limit, $offset);
    }

    /**
     * Mjesta grupirana po tipu: ukupno i slobodno sada.
     *
     * @param list<array<string, mixed>> $mjesta
     * @return array<string, array{ukupno: int, slobodno: int}>
     */
    public static function poTipu(array $mjesta): array
    {
        $rez = [];
        foreach ($mjesta as $m) {
            if (!(bool) $m['aktivno']) {
                continue;
            }
            $rez[$m['tip']] ??= ['ukupno' => 0, 'slobodno' => 0];
            $rez[$m['tip']]['ukupno']++;
            if (!(bool) $m['zauzeto'] && !(bool) $m['rezervirano']) {
                $rez[$m['tip']]['slobodno']++;
            }
        }

        return $rez;
    }

    /**
     * Dostupnost u terminu. Bez termina gleda se trenutno stanje (sljedećih sat vremena).
     *
     * @param array<string, mixed> $p parkiralište
     * @return array<string, mixed>
     */
    public function dostupnost(array $p, ?DateTimeImmutable $od, ?DateTimeImmutable $do, ?string $tip): array
    {
        $sada = Vrijeme::sada();
        $od ??= $sada;
        $do ??= $od->modify('+1 hour');

        $mjesta = $this->slobodnaMjesta((int) $p['id'], $od, $do, $tip);
        $sva = $this->repo->mjestaZaTermin((int) $p['id'], $od, $do, $tip);
        $poTipu = [];
        foreach ($sva as $m) {
            $poTipu[$m['tip']] ??= ['ukupno' => 0, 'slobodno' => 0];
            $poTipu[$m['tip']]['ukupno']++;
        }
        foreach ($mjesta as $m) {
            $poTipu[$m['tip']]['slobodno']++;
        }

        $procjena = null;
        $cjenik = $this->repo->vazeciCjenik((int) $p['id'], $od);
        if ($cjenik !== null) {
            $minute = intdiv($do->getTimestamp() - $od->getTimestamp(), 60);
            $procjena = Obracun::izracunaj(
                $minute,
                (float) $cjenik['cijena_po_satu'],
                $cjenik['dnevni_maksimum'] === null ? null : (float) $cjenik['dnevni_maksimum'],
            );
        }

        return [
            'parkiraliste_id'       => (int) $p['id'],
            'od'                    => $od->format(DATE_ATOM),
            'do'                    => $do->format(DATE_ATOM),
            'unutar_radnog_vremena' => RadnoVrijeme::pokrivaTermin($p['radi_od'], $p['radi_do'], $od, $do),
            'ukupno'                => count($sva),
            'slobodno'              => count($mjesta),
            'po_tipu'               => $poTipu,
            'slobodna_mjesta'       => array_map(static fn (array $m): array => [
                'id'     => (int) $m['id'],
                'oznaka' => $m['oznaka'],
                'tip'    => $m['tip'],
            ], $mjesta),
            'procijenjena_cijena'   => $procjena,
        ];
    }

    /**
     * Aktivna mjesta slobodna u terminu [od, do): bez preklapajuće rezervacije, a mjesto
     * na kojem je trenutno vozilo ne nudi se za termine koji počinju uskoro.
     *
     * @return list<array<string, mixed>>
     */
    public function slobodnaMjesta(int $parkiralisteId, DateTimeImmutable $od, DateTimeImmutable $do, ?string $tip): array
    {
        return self::slobodnaMjestaIz($this->repo, $parkiralisteId, $od, $do, $tip);
    }

    /** @return list<array<string, mixed>> */
    public static function slobodnaMjestaIz(
        ParkiralisteRepository $repo,
        int $parkiralisteId,
        DateTimeImmutable $od,
        DateTimeImmutable $do,
        ?string $tip,
    ): array {
        $granica = Vrijeme::sada()->modify('+' . self::ZAUZETO_BLOKIRA_MINUTA . ' minutes');

        return array_values(array_filter(
            $repo->mjestaZaTermin($parkiralisteId, $od, $do, $tip),
            static fn (array $m): bool => !(bool) $m['rezervirano'] && !((bool) $m['zauzeto'] && $od < $granica),
        ));
    }

    // ---- administracija ----

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $podaci
     * @return array{0: array<string, mixed>, 1: ?array{uspjeh: bool, poruka: ?string}}
     */
    public function stvori(array $admin, array $podaci): array
    {
        $v = new Validator($podaci);
        $v->samoPolja(['naziv', 'adresa', 'grad', 'radi_od', 'radi_do', 'geografska_sirina', 'geografska_duzina']);
        $p = [
            'naziv'   => $v->tekst('naziv', 2, 100),
            'adresa'  => $v->tekst('adresa', 2, 190),
            'grad'    => $v->tekst('grad', 2, 80),
            'radi_od' => $v->vrijemeDana('radi_od', false) ?? '00:00:00',
            'radi_do' => $v->vrijemeDana('radi_do', false) ?? '24:00:00',
        ];
        [$p['geografska_sirina'], $p['geografska_duzina']] = $this->koordinate($v);
        $this->provjeriRadnoVrijeme($v, $p['radi_od'], $p['radi_do']);
        $v->provjeri();

        $id = $this->repo->stvori($p);
        $this->dnevnik->zapisi($admin, 'stvaranje', 'parkiraliste', $id);

        $geokodiranje = null;
        if ($p['geografska_sirina'] === null) {
            $geokodiranje = $this->geokodiranje->geokodirajParkiraliste($id, $p['adresa'], $p['grad']);
        }

        return [$this->repo->nadji($id), $geokodiranje];
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $podaci
     * @return array{0: array<string, mixed>, 1: ?array{uspjeh: bool, poruka: ?string}}
     */
    public function uredi(array $admin, int $id, array $podaci): array
    {
        $postojece = $this->dohvati($id, true);

        $v = new Validator($podaci);
        $v->samoPolja(['naziv', 'adresa', 'grad', 'radi_od', 'radi_do', 'geografska_sirina', 'geografska_duzina', 'aktivno']);
        $polja = [];
        if ($v->ima('naziv')) {
            $polja['naziv'] = $v->tekst('naziv', 2, 100);
        }
        if ($v->ima('adresa')) {
            $polja['adresa'] = $v->tekst('adresa', 2, 190);
        }
        if ($v->ima('grad')) {
            $polja['grad'] = $v->tekst('grad', 2, 80);
        }
        if ($v->ima('radi_od')) {
            $polja['radi_od'] = $v->vrijemeDana('radi_od');
        }
        if ($v->ima('radi_do')) {
            $polja['radi_do'] = $v->vrijemeDana('radi_do');
        }
        if ($v->ima('aktivno')) {
            $polja['aktivno'] = $v->logicki('aktivno');
        }
        $saKoordinatama = $v->ima('geografska_sirina') || $v->ima('geografska_duzina');
        if ($saKoordinatama) {
            [$polja['geografska_sirina'], $polja['geografska_duzina']] = $this->koordinate($v);
            $polja['geokodirano'] = null; // ručno unesene koordinate
            $polja['geokod_adresa'] = null;
        }
        $this->provjeriRadnoVrijeme(
            $v,
            $polja['radi_od'] ?? $postojece['radi_od'],
            $polja['radi_do'] ?? $postojece['radi_do'],
        );
        if ($polja === [] && !$v->imaGresaka()) {
            $v->dodajGresku('naziv', 'Nije poslano nijedno polje za izmjenu.');
        }
        $v->provjeri();

        if (($polja['aktivno'] ?? true) === false && (bool) $postojece['aktivno'] && $this->repo->uUporabi($id)) {
            throw HttpException::sukob('PARKIRALISTE_U_UPORABI', 'Na parkiralištu su vozila ili aktivne rezervacije, pa se ne može deaktivirati.');
        }

        $adresaPromijenjena = (isset($polja['adresa']) && $polja['adresa'] !== $postojece['adresa'])
            || (isset($polja['grad']) && $polja['grad'] !== $postojece['grad']);
        if ($adresaPromijenjena && !$saKoordinatama) {
            // stare koordinate više ne odgovaraju adresi
            $polja += ['geografska_sirina' => null, 'geografska_duzina' => null, 'geokodirano' => null, 'geokod_adresa' => null];
        }

        $this->repo->azuriraj($id, $polja);
        $this->dnevnik->zapisi($admin, isset($polja['aktivno']) && !$polja['aktivno'] ? 'deaktivacija' : 'izmjena', 'parkiraliste', $id);

        $geokodiranje = null;
        if ($adresaPromijenjena && !$saKoordinatama) {
            $geokodiranje = $this->geokodiranje->geokodirajParkiraliste(
                $id,
                $polja['adresa'] ?? $postojece['adresa'],
                $polja['grad'] ?? $postojece['grad'],
            );
        }

        return [$this->repo->nadji($id), $geokodiranje];
    }

    /** @param array<string, mixed> $admin */
    public function deaktiviraj(array $admin, int $id): void
    {
        $p = $this->dohvati($id, true);
        if (!(bool) $p['aktivno']) {
            return;
        }
        if ($this->repo->uUporabi($id)) {
            throw HttpException::sukob('PARKIRALISTE_U_UPORABI', 'Na parkiralištu su vozila ili aktivne rezervacije, pa se ne može deaktivirati.');
        }
        $this->repo->azuriraj($id, ['aktivno' => false]);
        $this->dnevnik->zapisi($admin, 'deaktivacija', 'parkiraliste', $id);
    }

    /**
     * @param array<string, mixed> $admin
     * @return array{0: array<string, mixed>, 1: array{uspjeh: bool, poruka: ?string}}
     */
    public function geokodiraj(array $admin, int $id): array
    {
        $p = $this->dohvati($id, true);
        $rezultat = $this->geokodiranje->geokodirajParkiraliste($id, $p['adresa'], $p['grad']);
        if (!$rezultat['uspjeh']) {
            throw new HttpException(503, 'SERVIS_NEDOSTUPAN', (string) $rezultat['poruka']);
        }
        $this->dnevnik->zapisi($admin, 'geokodiranje', 'parkiraliste', $id);

        return [$this->repo->nadji($id), $rezultat];
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $podaci
     * @return array<string, mixed> novo mjesto
     */
    public function dodajMjesto(array $admin, int $parkiralisteId, array $podaci): array
    {
        $this->dohvati($parkiralisteId, true);
        $v = new Validator($podaci);
        $v->samoPolja(['oznaka', 'tip']);
        $oznaka = $v->tekst('oznaka', 1, 20);
        $tip = $v->izbor('tip', self::TIPOVI, false) ?? 'standardno';
        $v->provjeri();

        try {
            $id = $this->repo->stvoriMjesto($parkiralisteId, $oznaka, $tip);
        } catch (PDOException $e) {
            if (Database::jeDuplikat($e)) {
                throw HttpException::sukob('SUKOB', 'Mjesto s tom oznakom već postoji na parkiralištu.');
            }
            throw $e;
        }
        $this->dnevnik->zapisi($admin, 'stvaranje', 'mjesto', $id);

        return $this->mjestoSaStanjem($parkiralisteId, $id);
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $podaci
     * @return array<string, mixed>
     */
    public function urediMjesto(array $admin, int $id, array $podaci): array
    {
        $mjesto = $this->repo->mjesto($id);
        if ($mjesto === null) {
            throw HttpException::nijePronadeno('Parkirno mjesto ne postoji.');
        }
        $v = new Validator($podaci);
        $v->samoPolja(['oznaka', 'tip', 'aktivno']);
        $polja = [];
        if ($v->ima('oznaka')) {
            $polja['oznaka'] = $v->tekst('oznaka', 1, 20);
        }
        if ($v->ima('tip')) {
            $polja['tip'] = $v->izbor('tip', self::TIPOVI);
        }
        if ($v->ima('aktivno')) {
            $polja['aktivno'] = $v->logicki('aktivno');
        }
        if ($polja === [] && !$v->imaGresaka()) {
            $v->dodajGresku('oznaka', 'Nije poslano nijedno polje za izmjenu.');
        }
        $v->provjeri();

        if (($polja['aktivno'] ?? true) === false && (bool) $mjesto['aktivno'] && $this->repo->mjestoUUporabi($id)) {
            throw HttpException::sukob('MJESTO_ZAUZETO', 'Na mjestu je vozilo ili ima aktivnu rezervaciju, pa se ne može deaktivirati.');
        }

        try {
            $this->repo->azurirajMjesto($id, $polja);
        } catch (PDOException $e) {
            if (Database::jeDuplikat($e)) {
                throw HttpException::sukob('SUKOB', 'Mjesto s tom oznakom već postoji na parkiralištu.');
            }
            throw $e;
        }
        $this->dnevnik->zapisi($admin, 'izmjena', 'mjesto', $id);

        return $this->mjestoSaStanjem((int) $mjesto['parkiraliste_id'], $id);
    }

    /** @return array<string, mixed> */
    private function mjestoSaStanjem(int $parkiralisteId, int $mjestoId): array
    {
        foreach ($this->repo->mjesta($parkiralisteId, true) as $m) {
            if ((int) $m['id'] === $mjestoId) {
                return $m;
            }
        }
        throw HttpException::nijePronadeno('Parkirno mjesto ne postoji.');
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $podaci
     * @return array<string, mixed> novi cjenik
     */
    public function dodajCjenik(array $admin, int $parkiralisteId, array $podaci): array
    {
        $this->dohvati($parkiralisteId, true);
        $v = new Validator($podaci);
        $v->samoPolja(['cijena_po_satu', 'dnevni_maksimum', 'vrijedi_od']);
        $cijena = $v->iznos('cijena_po_satu', 0, 999999);
        $maksimum = $v->jeNull('dnevni_maksimum') ? null : $v->iznos('dnevni_maksimum', 0, 999999, false);
        $od = $v->datumVrijeme('vrijedi_od');
        $v->provjeri();

        $id = $this->db->transakcija(function () use ($parkiralisteId, $cijena, $maksimum, $od): int {
            $this->repo->zakljucaj($parkiralisteId); // istodobna dodavanja cjenika čekaju jedno drugo
            $zadnji = $this->repo->zadnjiPocetakCjenika($parkiralisteId);
            if ($zadnji !== null && Vrijeme::zaBazu($od) <= $zadnji) {
                throw HttpException::validacija([
                    'vrijedi_od' => 'Novi cjenik mora početi nakon početka zadnjeg cjenika (' . Vrijeme::iso($zadnji) . ').',
                ]);
            }

            return $this->repo->dodajCjenik($parkiralisteId, $cijena, $maksimum, $od);
        });
        $this->dnevnik->zapisi($admin, 'stvaranje', 'cjenik', $id);

        return $this->repo->cjenik($id);
    }

    /** @return array{0: ?string, 1: ?string} koordinate kao tekst za DECIMAL stupce */
    private function koordinate(Validator $v): array
    {
        $imaS = $v->ima('geografska_sirina') && !$v->jeNull('geografska_sirina');
        $imaD = $v->ima('geografska_duzina') && !$v->jeNull('geografska_duzina');
        if (!$imaS && !$imaD) {
            return [null, null];
        }
        if ($imaS !== $imaD) {
            $v->dodajGresku($imaS ? 'geografska_duzina' : 'geografska_sirina', 'Koordinate se unose u paru (širina i dužina).');

            return [null, null];
        }
        $s = $v->decimalni('geografska_sirina', -90, 90);
        $d = $v->decimalni('geografska_duzina', -180, 180);
        if ($s === null || $d === null) {
            return [null, null];
        }

        return [number_format($s, 7, '.', ''), number_format($d, 7, '.', '')];
    }

    private function provjeriRadnoVrijeme(Validator $v, ?string $od, ?string $do): void
    {
        if ($od !== null && $do !== null && Vrijeme::minuteDana($do) <= Vrijeme::minuteDana($od)) {
            $v->dodajGresku('radi_do', 'Kraj radnog vremena mora biti nakon početka.');
        }
    }
}
