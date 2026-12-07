<?php

declare(strict_types=1);

namespace SmartPark\Services;

use finfo;
use SmartPark\Core\Auth;
use SmartPark\Core\Database;
use SmartPark\Core\HttpException;
use SmartPark\Core\Vrijeme;
use SmartPark\Repositories\ObavijestRepository;
use Throwable;

/**
 * Upload, zamjena, brisanje i posluživanje slike obavijesti.
 * - vrsta se određuje iz sadržaja datoteke (finfo + getimagesize), ne iz imena ni zaglavlja preglednika;
 * - datoteka dobiva nasumično ime s ekstenzijom prema stvarnoj vrsti;
 * - sprema se u backend/storage/uploads, izvan javne mape, i poslužuje se samo kroz API.
 */
final class SlikeServis
{
    public const VRSTE = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly ObavijestRepository $obavijesti,
        private readonly string $mapa,
        private readonly int $maxBajtova,
        private readonly int $maxDimenzija,
        private readonly Dnevnik $dnevnik,
    ) {
    }

    /**
     * @param array<string, mixed> $korisnik
     * @param array<string, mixed>|null $datoteka element iz $_FILES
     */
    public function postavi(array $korisnik, int $obavijestId, ?array $datoteka, int $contentLength): void
    {
        if ($datoteka === null) {
            // prevelik zahtjev (post_max_size) dolazi bez $_FILES
            if ($contentLength > $this->maxBajtova) {
                throw $this->prevelika();
            }
            throw HttpException::validacija(['slika' => 'Pošaljite sliku u polju "slika" (multipart/form-data).']);
        }

        $greska = $datoteka['error'] ?? UPLOAD_ERR_NO_FILE;
        if (is_array($greska)) {
            throw HttpException::validacija(['slika' => 'Pošaljite jednu sliku.']);
        }
        match ($greska) {
            UPLOAD_ERR_OK => null,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => throw $this->prevelika(),
            UPLOAD_ERR_NO_FILE => throw HttpException::validacija(['slika' => 'Datoteka nije odabrana.']),
            default => throw HttpException::validacija(['slika' => 'Prijenos datoteke nije uspio. Pokušajte ponovno.']),
        };

        $privremena = (string) $datoteka['tmp_name'];
        if (!is_uploaded_file($privremena)) {
            throw HttpException::validacija(['slika' => 'Prijenos datoteke nije uspio.']);
        }
        $velicina = (int) filesize($privremena);
        if ($velicina > $this->maxBajtova) {
            throw $this->prevelika();
        }
        if ($velicina === 0) {
            throw HttpException::validacija(['slika' => 'Datoteka je prazna.']);
        }

        // stvarna vrsta prema sadržaju
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($privremena);
        $info = @getimagesize($privremena);
        if (!isset(self::VRSTE[$mime]) || $info === false || ($info['mime'] ?? null) !== $mime) {
            throw new HttpException(415, 'NEPODRZANI_TIP', 'Dopuštene su samo slike JPEG, PNG i WebP.');
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] > $this->maxDimenzija || $info[1] > $this->maxDimenzija) {
            throw HttpException::validacija(['slika' => sprintf('Slika smije imati najviše %1$d × %1$d piksela.', $this->maxDimenzija)]);
        }

        $novoIme = bin2hex(random_bytes(16)) . '.' . self::VRSTE[$mime];
        $odrediste = $this->mapa . '/' . $novoIme;
        if (!move_uploaded_file($privremena, $odrediste)) {
            throw new \RuntimeException('Spremanje slike nije uspjelo.');
        }
        @chmod($odrediste, 0640);

        $izvorniNaziv = mb_substr(basename((string) ($datoteka['name'] ?? 'slika')), 0, 190);
        try {
            $staro = $this->db->transakcija(function () use ($obavijestId, $novoIme, $izvorniNaziv, $mime, $velicina): ?string {
                $stara = $this->obavijesti->slikaObavijesti($obavijestId);
                $this->obavijesti->obrisiSliku($obavijestId);
                $this->obavijesti->spremiSliku($obavijestId, $novoIme, $izvorniNaziv, $mime, $velicina);
                $this->obavijesti->oznaciIzmjenu($obavijestId);

                return $stara['naziv_datoteke'] ?? null;
            });
        } catch (Throwable $e) {
            @unlink($odrediste); // baza nije ažurirana, nova datoteka se uklanja
            throw $e;
        }

        if ($staro !== null) {
            $this->obrisiDatoteku($staro); // zamjena: stara datoteka više nije potrebna
        }
        $this->dnevnik->zapisi($korisnik, 'slika_postavljena', 'obavijest', $obavijestId);
    }

    /** @param array<string, mixed> $korisnik */
    public function ukloni(array $korisnik, int $obavijestId): void
    {
        $slika = $this->obavijesti->slikaObavijesti($obavijestId);
        if ($slika === null) {
            throw HttpException::nijePronadeno('Obavijest nema sliku.');
        }
        $this->db->transakcija(function () use ($obavijestId): void {
            $this->obavijesti->obrisiSliku($obavijestId);
            $this->obavijesti->oznaciIzmjenu($obavijestId);
        });
        $this->obrisiDatoteku($slika['naziv_datoteke']);
        $this->dnevnik->zapisi($korisnik, 'slika_uklonjena', 'obavijest', $obavijestId);
    }

    public function obrisiDatoteku(string $naziv): void
    {
        // naziv dolazi iz baze, ali se ipak provjerava da ne može izaći iz mape uploads
        if (preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $naziv) && is_file($this->mapa . '/' . $naziv)) {
            @unlink($this->mapa . '/' . $naziv);
        }
    }

    /**
     * Putanja i vrsta slike za posluživanje; neobjavljene vide samo autor i administrator.
     *
     * @param array<string, mixed>|null $korisnik
     * @return array{putanja: string, mime: string, javno: bool}
     */
    public function zaPosluzivanje(string $naziv, ?array $korisnik): array
    {
        $slika = $this->obavijesti->slikaPoDatoteci($naziv);
        $putanja = $this->mapa . '/' . $naziv;
        if ($slika === null || !is_file($putanja)) {
            throw HttpException::nijePronadeno('Slika ne postoji.');
        }

        $javno = $slika['status'] === 'objavljena'
            && $slika['objavljeno'] !== null
            && Vrijeme::izBaze($slika['objavljeno']) <= Vrijeme::sada();
        $ovlasten = $korisnik !== null
            && ($korisnik['uloga'] === Auth::ADMIN || (int) $korisnik['id'] === (int) $slika['autor_id']);
        if (!$javno && !$ovlasten) {
            throw HttpException::nijePronadeno('Slika ne postoji.');
        }

        return ['putanja' => $putanja, 'mime' => $slika['mime_tip'], 'javno' => $javno];
    }

    private function prevelika(): HttpException
    {
        return new HttpException(413, 'PREVELIKA_DATOTEKA', sprintf(
            'Slika je prevelika (najviše %d MB).',
            (int) round($this->maxBajtova / 1024 / 1024),
        ));
    }
}
