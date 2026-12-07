<?php

declare(strict_types=1);

namespace SmartPark\Services;

use SmartPark\Core\Auth;
use SmartPark\Core\HttpException;
use SmartPark\Core\Validator;
use SmartPark\Core\Vrijeme;
use SmartPark\Repositories\KategorijaRepository;
use SmartPark\Repositories\ObavijestRepository;
use SmartPark\Repositories\ParkiralisteRepository;

/**
 * Obavijesti (CMS). Radnik upravlja samo vlastitim obavijestima, administrator svima.
 * Status: nacrt -> objavljena -> povucena (i natrag); javno su vidljive samo objavljene.
 */
final class ObavijestiServis
{
    public const STATUSI = ['nacrt', 'objavljena', 'povucena'];

    public function __construct(
        private readonly ObavijestRepository $obavijesti,
        private readonly KategorijaRepository $kategorije,
        private readonly ParkiralisteRepository $parkiralista,
        private readonly HtmlSanitizer $sanitizer,
        private readonly SlikeServis $slike,
        private readonly Dnevnik $dnevnik,
    ) {
    }

    /**
     * Dohvat za uređivanje uz provjeru vlasništva.
     *
     * @param array<string, mixed> $korisnik
     * @return array<string, mixed>
     */
    public function zaUredjivanje(array $korisnik, int $id): array
    {
        $o = $this->obavijesti->nadji($id);
        if ($o === null) {
            throw HttpException::nijePronadeno('Obavijest ne postoji.');
        }
        if ($korisnik['uloga'] !== Auth::ADMIN && (int) $o['autor_id'] !== (int) $korisnik['id']) {
            throw HttpException::zabranjeno('Možete uređivati samo vlastite obavijesti.');
        }

        return $o;
    }

    /**
     * @param array<string, mixed> $korisnik
     * @param array<string, mixed> $podaci
     * @return array<string, mixed>
     */
    public function stvori(array $korisnik, array $podaci): array
    {
        $v = new Validator($podaci);
        $v->samoPolja(['naslov', 'sazetak', 'sadrzaj', 'kategorija_id', 'parkiraliste_id', 'status', 'autor_id']);
        $p = $this->polja($v, true);
        $status = $v->izbor('status', ['nacrt', 'objavljena'], false) ?? 'nacrt';
        $v->provjeri();
        // autor je uvijek prijavljeni korisnik; autor_id iz zahtjeva se zanemaruje

        $id = $this->obavijesti->stvori($p + [
            'autor_id'   => (int) $korisnik['id'],
            'status'     => $status,
            'objavljeno' => $status === 'objavljena' ? Vrijeme::zaBazu(Vrijeme::sada()) : null,
        ]);
        $this->dnevnik->zapisi($korisnik, 'stvaranje', 'obavijest', $id);
        if ($status === 'objavljena') {
            $this->dnevnik->zapisi($korisnik, 'objava', 'obavijest', $id);
        }

        return $this->obavijesti->nadji($id);
    }

    /**
     * @param array<string, mixed> $korisnik
     * @param array<string, mixed> $podaci
     * @return array<string, mixed>
     */
    public function uredi(array $korisnik, int $id, array $podaci): array
    {
        $postojeca = $this->zaUredjivanje($korisnik, $id);

        $v = new Validator($podaci);
        $v->samoPolja(['naslov', 'sazetak', 'sadrzaj', 'kategorija_id', 'parkiraliste_id', 'status']);
        $polja = $this->polja($v, false);
        $status = $v->ima('status') ? $v->izbor('status', self::STATUSI) : null;
        if ($polja === [] && $status === null && !$v->imaGresaka()) {
            $v->dodajGresku('naslov', 'Nije poslano nijedno polje za izmjenu.');
        }
        $v->provjeri();

        $radnja = 'izmjena';
        if ($status !== null && $status !== $postojeca['status']) {
            $polja['status'] = $status;
            if ($status === 'objavljena') {
                $polja['objavljeno'] = Vrijeme::zaBazu(Vrijeme::sada());
                $radnja = 'objava';
            } elseif ($status === 'povucena') {
                $radnja = 'povlacenje';
            } else {
                $polja['objavljeno'] = null; // natrag u nacrt
            }
        }

        if ($polja !== []) {
            $this->obavijesti->azuriraj($id, $polja);
            $this->dnevnik->zapisi($korisnik, $radnja, 'obavijest', $id);
        }

        return $this->obavijesti->nadji($id);
    }

    /** @param array<string, mixed> $korisnik */
    public function obrisi(array $korisnik, int $id): void
    {
        $this->zaUredjivanje($korisnik, $id);
        $slika = $this->obavijesti->slikaObavijesti($id);
        // redak u tablici slike briše se kaskadno (ON DELETE CASCADE)
        $this->obavijesti->obrisi($id);
        if ($slika !== null) {
            $this->slike->obrisiDatoteku($slika['naziv_datoteke']);
        }
        $this->dnevnik->zapisi($korisnik, 'brisanje', 'obavijest', $id);
    }

    /**
     * Zajednička provjera polja za stvaranje (sva obavezna) i izmjenu (samo poslana).
     *
     * @return array<string, mixed>
     */
    private function polja(Validator $v, bool $novo): array
    {
        $p = [];
        if ($novo || $v->ima('naslov')) {
            $p['naslov'] = $v->tekst('naslov', 3, 180);
        }
        if ($novo || $v->ima('sazetak')) {
            $p['sazetak'] = $v->tekst('sazetak', 1, 500);
        }
        if ($novo || $v->ima('sadrzaj')) {
            $sirovo = $v->tekst('sadrzaj', 1, 100000);
            if ($sirovo !== null) {
                $cisto = $this->sanitizer->ocisti($sirovo);
                if (!HtmlSanitizer::imaTeksta($cisto)) {
                    $v->dodajGresku('sadrzaj', 'Sadržaj nema teksta nakon uklanjanja nedopuštenog HTML-a.');
                }
                $p['sadrzaj'] = $cisto;
            }
        }
        if ($novo || $v->ima('kategorija_id')) {
            $kategorija = $v->id('kategorija_id');
            if ($kategorija !== null && !$this->kategorije->postoji($kategorija)) {
                $v->dodajGresku('kategorija_id', 'Kategorija ne postoji.');
            }
            $p['kategorija_id'] = $kategorija;
        }
        if ($v->ima('parkiraliste_id')) {
            $parkiraliste = $v->jeNull('parkiraliste_id') ? null : $v->id('parkiraliste_id');
            if ($parkiraliste !== null && !$this->parkiralista->postoji($parkiraliste)) {
                $v->dodajGresku('parkiraliste_id', 'Parkiralište ne postoji.');
            }
            $p['parkiraliste_id'] = $parkiraliste;
        } elseif ($novo) {
            $p['parkiraliste_id'] = null;
        }

        return $p;
    }
}
