<?php

declare(strict_types=1);

/*
 * Testni scenariji API-ja: stvarni HTTP zahtjevi prema pokrenutom poslužitelju.
 * Za svaki scenarij ispisuje očekivani i dobiveni rezultat (Markdown tablica za docs/testiranje.md).
 *
 * Pokretanje (iz mape backend, uz pokrenut poslužitelj: composer serve):
 *   PowerShell:  $env:SMARTPARK_TEST_LOZINKA = '...'; php tests/scenariji.php
 *   Bash:        SMARTPARK_TEST_LOZINKA='...' php tests/scenariji.php
 * Lozinka testnih računa nije u repozitoriju. Adresa API-ja: SMARTPARK_API (zadano http://localhost:8000/api/v1).
 *
 * Skripta mijenja podatke u lokalnoj bazi: registrira nove testne korisnike, evidentira jedno
 * parkiranje i dodaje zapise u dnevnik. Obavijesti, kategorije i rezervacije koje stvori uklanja ili otkazuje.
 */

const PNG_1x1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

final class Klijent
{
    private string $kolacici;
    private ?string $csrf = null;

    public function __construct(private readonly string $baza)
    {
        $this->kolacici = tempnam(sys_get_temp_dir(), 'sp');
    }

    public function __destruct()
    {
        @unlink($this->kolacici);
    }

    /** @return array{status: int, json: mixed, tijelo: string, zaglavlja: array<string, string>} */
    public function zahtjev(string $metoda, string $putanja, mixed $tijelo = null, ?array $multipart = null, bool $csrf = true): array
    {
        if ($csrf && $metoda !== 'GET' && $this->csrf === null) {
            $this->osvjeziCsrf();
        }
        $zaglavlja = [];
        $ch = curl_init($this->baza . $putanja);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $metoda,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_COOKIEJAR      => $this->kolacici,
            CURLOPT_COOKIEFILE     => $this->kolacici,
            CURLOPT_TIMEOUT        => 20,
        ]);
        $h = ['Accept: application/json'];
        if ($csrf && $metoda !== 'GET' && $this->csrf !== null) {
            $h[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        if ($multipart !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart);
        } elseif ($tijelo !== null) {
            $h[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($tijelo) ? $tijelo : json_encode($tijelo));
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
        $odgovor = curl_exec($ch);
        if ($odgovor === false) {
            throw new RuntimeException('Poslužitelj ne odgovara: ' . curl_error($ch));
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $velicinaZaglavlja = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        foreach (explode("\r\n", substr($odgovor, 0, $velicinaZaglavlja)) as $redak) {
            if (str_contains($redak, ':')) {
                [$k, $v] = explode(':', $redak, 2);
                $zaglavlja[strtolower(trim($k))] = trim($v);
            }
        }
        $tijeloOdgovora = substr($odgovor, $velicinaZaglavlja);

        return [
            'status'    => $status,
            'json'      => json_decode($tijeloOdgovora, true),
            'tijelo'    => $tijeloOdgovora,
            'zaglavlja' => $zaglavlja,
        ];
    }

    public function osvjeziCsrf(): void
    {
        $this->csrf = $this->zahtjev('GET', '/auth/csrf')['json']['data']['csrf_token'] ?? null;
    }

    /** @return array<string, mixed> odgovor prijave */
    public function prijavi(string $email, string $lozinka): array
    {
        $o = $this->zahtjev('POST', '/auth/prijava', ['email' => $email, 'lozinka' => $lozinka]);
        if ($o['status'] === 200) {
            $this->csrf = $o['json']['data']['csrf_token'];
        }

        return $o;
    }
}

$baza = getenv('SMARTPARK_API') ?: 'http://localhost:8000/api/v1';
$lozinka = getenv('SMARTPARK_TEST_LOZINKA');
if (!$lozinka) {
    fwrite(STDERR, "Postavite varijablu SMARTPARK_TEST_LOZINKA (lozinka testnih računa).\n");
    exit(2);
}

$rezultati = [];
/** Bilježi scenarij: $uspjeh je stvarna provjera, $dobiveno opis onoga što je API vratio. */
function scenarij(string $naziv, string $ocekivano, string $dobiveno, bool $uspjeh): void
{
    global $rezultati;
    $rezultati[] = [$naziv, $ocekivano, $dobiveno, $uspjeh];
    fwrite(STDERR, ($uspjeh ? '  OK  ' : ' FAIL ') . $naziv . ' -> ' . $dobiveno . "\n");
}
function opis(array $o): string
{
    $kod = $o['json']['greska']['kod'] ?? null;

    return $o['status'] . ($kod ? ' ' . $kod : '');
}

$anon = new Klijent($baza);
$admin = new Klijent($baza);
$radnik1 = new Klijent($baza);
$radnik2 = new Klijent($baza);
$korisnik1 = new Klijent($baza);
$korisnik2 = new Klijent($baza);

// ---------------- registracija i prijava ----------------
$novi = 'test' . time() . '@example.test';
$o = $anon->zahtjev('POST', '/auth/registracija', ['ime' => 'Test', 'prezime' => 'Scenarij', 'email' => $novi, 'lozinka' => 'TestLozinka123']);
scenarij('Registracija s valjanim podacima', '201, uloga korisnik', opis($o) . ', uloga ' . ($o['json']['data']['uloga'] ?? '-'),
    $o['status'] === 201 && ($o['json']['data']['uloga'] ?? '') === 'korisnik');

$o = $anon->zahtjev('POST', '/auth/registracija', ['ime' => '', 'prezime' => 'X', 'email' => 'nije-email', 'lozinka' => 'kratka']);
scenarij('Registracija s nevaljanim podacima', '400 VALIDACIJA (ime, email, lozinka)',
    opis($o) . ' (' . implode(', ', array_keys($o['json']['greska']['polja'] ?? [])) . ')',
    $o['status'] === 400 && count(array_intersect(['ime', 'email', 'lozinka'], array_keys($o['json']['greska']['polja'] ?? []))) === 3);

$o = $anon->zahtjev('POST', '/auth/registracija', ['ime' => 'Dupli', 'prezime' => 'Račun', 'email' => 'KORISNIK1@example.test', 'lozinka' => 'TestLozinka123']);
scenarij('Registracija već postojeće e-mail adrese', '409 EMAIL_ZAUZET', opis($o), $o['status'] === 409 && ($o['json']['greska']['kod'] ?? '') === 'EMAIL_ZAUZET');

$o = $anon->zahtjev('POST', '/auth/registracija', ['ime' => 'Zli', 'prezime' => 'Admin', 'email' => 'x' . $novi, 'lozinka' => 'TestLozinka123', 'uloga' => 'administrator']);
scenarij('Registracija s poljem uloga=administrator', '201, uloga korisnik (polje se zanemaruje)', opis($o) . ', uloga ' . ($o['json']['data']['uloga'] ?? '-'),
    $o['status'] === 201 && ($o['json']['data']['uloga'] ?? '') === 'korisnik');

$o = (new Klijent($baza))->prijavi('korisnik1@example.test', 'PogresnaLozinka1');
scenarij('Prijava s pogrešnom lozinkom', '401 POGRESNI_PODACI', opis($o), $o['status'] === 401);

$o = (new Klijent($baza))->prijavi('neaktivni@example.test', $lozinka);
scenarij('Prijava deaktiviranog korisnika', '403 RACUN_DEAKTIVIRAN', opis($o), $o['status'] === 403 && ($o['json']['greska']['kod'] ?? '') === 'RACUN_DEAKTIVIRAN');

foreach ([[$admin, 'admin', 'administrator'], [$radnik1, 'radnik1', 'radnik'], [$radnik2, 'radnik2', 'radnik'], [$korisnik1, 'korisnik1', 'korisnik'], [$korisnik2, 'korisnik2', 'korisnik']] as [$k, $ime, $uloga]) {
    $o = $k->prijavi($ime . '@example.test', $lozinka);
    scenarij("Prijava s ispravnom lozinkom ($ime)", "200, uloga $uloga", opis($o) . ', uloga ' . ($o['json']['data']['korisnik']['uloga'] ?? '-'),
        $o['status'] === 200 && ($o['json']['data']['korisnik']['uloga'] ?? '') === $uloga);
}
if (!isset($o) || $o['status'] !== 200) {
    fwrite(STDERR, "Prijava testnih računa nije uspjela; provjerite lozinku i bazu.\n");
}

$o = $korisnik1->zahtjev('GET', '/auth/ja');
scenarij('Dohvat vlastitog profila', '200', opis($o), $o['status'] === 200 && ($o['json']['data']['email'] ?? '') === 'korisnik1@example.test');

// ---------------- ovlasti ----------------
$o = $anon->zahtjev('GET', '/korisnici');
scenarij('Pristup administraciji bez prijave', '401 NIJE_PRIJAVLJEN', opis($o), $o['status'] === 401);

$o = $korisnik1->zahtjev('GET', '/korisnici');
scenarij('Pristup administraciji kao korisnik', '403 ZABRANJENO', opis($o), $o['status'] === 403);

$o = $korisnik1->zahtjev('PATCH', '/profil', ['uloga' => 'administrator']);
scenarij('Korisnik pokušava promijeniti vlastitu ulogu (profil)', '400 VALIDACIJA', opis($o), $o['status'] === 400);

$o = $korisnik1->zahtjev('PATCH', '/korisnici/4', ['uloga' => 'administrator']);
scenarij('Korisnik pokušava promijeniti ulogu kroz administraciju', '403 ZABRANJENO', opis($o), $o['status'] === 403);
$o = $korisnik1->zahtjev('GET', '/auth/ja');
scenarij('Uloga korisnika nakon pokušaja', 'korisnik', $o['json']['data']['uloga'] ?? '-', ($o['json']['data']['uloga'] ?? '') === 'korisnik');

$o = $korisnik1->zahtjev('POST', '/kategorije', ['naziv' => 'Bez CSRF'], null, false);
scenarij('Zahtjev bez CSRF tokena', '403 CSRF', opis($o), $o['status'] === 403 && ($o['json']['greska']['kod'] ?? '') === 'CSRF');

$o = $admin->zahtjev('PATCH', '/korisnici/1', ['aktivan' => false]);
scenarij('Administrator pokušava deaktivirati sebe', '403 ZABRANJENO', opis($o), $o['status'] === 403);

// ---------------- obavijesti ----------------
$o = $radnik1->zahtjev('PATCH', '/obavijesti/2', ['naslov' => 'Tuđa obavijest']);
scenarij('Radnik mijenja tuđu obavijest', '403 ZABRANJENO', opis($o), $o['status'] === 403);

$o = $anon->zahtjev('GET', '/obavijesti/8');
scenarij('Javni dohvat neobjavljene obavijesti (nacrt iz seeda)', '404 NIJE_PRONADENO', opis($o), $o['status'] === 404);

$o = $anon->zahtjev('GET', '/obavijesti/10');
scenarij('Javni dohvat povučene obavijesti', '404 NIJE_PRONADENO', opis($o), $o['status'] === 404);

$o = $anon->zahtjev('GET', '/obavijesti?po_stranici=100');
$statusi = array_unique(array_map(static fn ($x) => $x['id'], $o['json']['data'] ?? []));
scenarij('Javni popis sadrži samo objavljene obavijesti', '200, bez ID-jeva 8, 9, 10', opis($o) . ', ' . count($statusi) . ' obavijesti',
    $o['status'] === 200 && array_intersect([8, 9, 10], $statusi) === []);

$o = $anon->zahtjev('GET', '/obavijesti?pretraga=nepostojeci-pojam-xyz');
scenarij('Pretraživanje bez pronađenih rezultata', '200, ukupno 0, prazan popis', opis($o) . ', ukupno ' . ($o['json']['meta']['ukupno'] ?? '-'),
    $o['status'] === 200 && ($o['json']['meta']['ukupno'] ?? -1) === 0 && ($o['json']['data'] ?? null) === []);

$o = $anon->zahtjev('GET', '/obavijesti?kategorija_id=3&po_stranici=1&stranica=2');
scenarij('Filtriranje po kategoriji i straničenje', '200, kategorija 3, stranica 2', opis($o) . ', meta ' . json_encode($o['json']['meta'] ?? null),
    $o['status'] === 200 && ($o['json']['meta']['stranica'] ?? 0) === 2 && array_unique(array_map(static fn ($x) => $x['kategorija']['id'], $o['json']['data'] ?? [])) === [3]);

$o = $radnik1->zahtjev('POST', '/obavijesti', [
    'naslov' => 'Test scenarija', 'sazetak' => 'Sažetak', 'kategorija_id' => 4,
    'sadrzaj' => '<p onclick="alert(1)">Tekst <strong>obavijesti</strong></p><script>alert("xss")</script>',
]);
$obavijestId = $o['json']['data']['id'] ?? 0;
scenarij('Stvaranje obavijesti (nacrt)', '201, status nacrt', opis($o) . ', status ' . ($o['json']['data']['status'] ?? '-'),
    $o['status'] === 201 && ($o['json']['data']['status'] ?? '') === 'nacrt');
scenarij('Sanitizacija HTML-a iz uređivača', 'bez <script> i onclick', $o['json']['data']['sadrzaj'] ?? '-',
    !str_contains($o['json']['data']['sadrzaj'] ?? '<script', '<script') && !str_contains($o['json']['data']['sadrzaj'] ?? 'onclick', 'onclick'));

$o = $anon->zahtjev('GET', "/obavijesti/$obavijestId");
scenarij('Javni dohvat novog nacrta', '404', opis($o), $o['status'] === 404);

$o = $radnik1->zahtjev('PATCH', "/obavijesti/$obavijestId", ['naslov' => 'Test scenarija (uređeno)']);
scenarij('Uređivanje vlastite obavijesti', '200, novi naslov', opis($o), $o['status'] === 200 && ($o['json']['data']['naslov'] ?? '') === 'Test scenarija (uređeno)');

// upload slike
$tmp = sys_get_temp_dir();
file_put_contents("$tmp/sp-zlo.png", "<?php echo 'hack'; ?>");
$o = $radnik1->zahtjev('POST', "/obavijesti/$obavijestId/slika", null, ['slika' => new CURLFile("$tmp/sp-zlo.png", 'image/png', 'slika.png')]);
scenarij('Prijenos nedopuštene datoteke (PHP kod s ekstenzijom .png)', '415 NEPODRZANI_TIP', opis($o), $o['status'] === 415);

file_put_contents("$tmp/sp-velika.png", base64_decode(PNG_1x1) . random_bytes(2_200_000));
$o = $radnik1->zahtjev('POST', "/obavijesti/$obavijestId/slika", null, ['slika' => new CURLFile("$tmp/sp-velika.png", 'image/png', 'velika.png')]);
scenarij('Prijenos prevelike datoteke (2,2 MB)', '413 PREVELIKA_DATOTEKA', opis($o), $o['status'] === 413);

file_put_contents("$tmp/sp-ok.png", base64_decode(PNG_1x1));
$o = $radnik1->zahtjev('POST', "/obavijesti/$obavijestId/slika", null, ['slika' => new CURLFile("$tmp/sp-ok.png", 'image/png', 'ok.png')]);
$slikaUrl = $o['json']['data']['slika_url'] ?? '';
scenarij('Prijenos valjane slike (PNG)', '200, slika_url', opis($o) . ', ' . $slikaUrl, $o['status'] === 200 && str_starts_with($slikaUrl, '/api/v1/slike/'));
$putanjaSlike = substr($slikaUrl, strlen('/api/v1'));

$o = $anon->zahtjev('GET', $putanjaSlike);
scenarij('Javni dohvat slike neobjavljene obavijesti', '404', opis($o), $o['status'] === 404);
$o = $radnik1->zahtjev('GET', $putanjaSlike);
scenarij('Autor dohvaća sliku svoje neobjavljene obavijesti', '200 image/png', $o['status'] . ' ' . ($o['zaglavlja']['content-type'] ?? ''),
    $o['status'] === 200 && ($o['zaglavlja']['content-type'] ?? '') === 'image/png');

$o = $radnik1->zahtjev('POST', "/obavijesti/$obavijestId/slika", null, ['slika' => new CURLFile("$tmp/sp-ok.png", 'image/png', 'nova.png')]);
$novaSlika = $o['json']['data']['slika_url'] ?? '';
$staraNakonZamjene = $radnik1->zahtjev('GET', $putanjaSlike);
scenarij('Zamjena slike (stara se briše)', '200 nova slika, stara 404', opis($o) . ', stara ' . $staraNakonZamjene['status'],
    $o['status'] === 200 && $novaSlika !== $slikaUrl && $staraNakonZamjene['status'] === 404);
$putanjaSlike = substr($novaSlika, strlen('/api/v1'));

$o = $radnik1->zahtjev('PATCH', "/obavijesti/$obavijestId", ['status' => 'objavljena']);
scenarij('Objavljivanje obavijesti', '200, status objavljena, datum objave', opis($o) . ', ' . ($o['json']['data']['objavljeno'] ?? 'null'),
    $o['status'] === 200 && ($o['json']['data']['status'] ?? '') === 'objavljena' && !empty($o['json']['data']['objavljeno']));
$o = $anon->zahtjev('GET', "/obavijesti/$obavijestId");
$slikaJavno = $anon->zahtjev('GET', $putanjaSlike);
scenarij('Javni dohvat objavljene obavijesti i slike', '200 i 200', $o['status'] . ' i ' . $slikaJavno['status'],
    $o['status'] === 200 && $slikaJavno['status'] === 200);

$o = $radnik1->zahtjev('PATCH', "/obavijesti/$obavijestId", ['status' => 'povucena']);
$javno = $anon->zahtjev('GET', "/obavijesti/$obavijestId");
scenarij('Povlačenje obavijesti iz javnog prikaza', '200, zatim javno 404', opis($o) . ', javno ' . $javno['status'],
    $o['status'] === 200 && $javno['status'] === 404);

$o = $radnik1->zahtjev('DELETE', "/obavijesti/$obavijestId/slika");
scenarij('Uklanjanje slike', '204 bez tijela', $o['status'] . ', tijelo ' . strlen($o['tijelo']) . ' B', $o['status'] === 204 && $o['tijelo'] === '');

$o = $radnik1->zahtjev('DELETE', "/obavijesti/$obavijestId");
scenarij('Brisanje obavijesti', '204 bez tijela i bez Content-Type', $o['status'] . ', tijelo ' . strlen($o['tijelo']) . ' B, Content-Type ' . ($o['zaglavlja']['content-type'] ?? 'nema'),
    $o['status'] === 204 && $o['tijelo'] === '' && !isset($o['zaglavlja']['content-type']));
$o = $radnik1->zahtjev('GET', "/cms/obavijesti/$obavijestId");
scenarij('Dohvat obrisane obavijesti', '404', opis($o), $o['status'] === 404);

// ---------------- kategorije ----------------
$o = $admin->zahtjev('DELETE', '/kategorije/1');
scenarij('Brisanje kategorije koja ima obavijesti', '409 KATEGORIJA_U_UPORABI', opis($o), $o['status'] === 409);
$o = $admin->zahtjev('POST', '/kategorije', ['naziv' => 'Privremena ' . time()]);
$katId = $o['json']['data']['id'] ?? 0;
$o2 = $admin->zahtjev('DELETE', "/kategorije/$katId");
scenarij('Stvaranje i brisanje prazne kategorije', '201, zatim 204', $o['status'] . ', ' . $o2['status'], $o['status'] === 201 && $o2['status'] === 204);
$o = $radnik1->zahtjev('POST', '/kategorije', ['naziv' => 'Radnikova']);
scenarij('Radnik pokušava stvoriti kategoriju', '403', opis($o), $o['status'] === 403);

// ---------------- parkirališta ----------------
$o = $anon->zahtjev('GET', '/parkiralista?grad=Zagreb');
scenarij('Popis parkirališta s filtrom grada', '200, 2 parkirališta u Zagrebu', opis($o) . ', ukupno ' . ($o['json']['meta']['ukupno'] ?? '-'),
    $o['status'] === 200 && ($o['json']['meta']['ukupno'] ?? 0) === 2 && ($o['zaglavlja']['content-type'] ?? '') === 'application/json; charset=utf-8');
$o = $anon->zahtjev('GET', '/parkiralista/999');
scenarij('Dohvat nepostojećeg zapisa', '404 NIJE_PRONADENO', opis($o), $o['status'] === 404);
$o = $anon->zahtjev('GET', '/parkiralista?tip=vip');
scenarij('Nevaljan parametar filtra', '400 VALIDACIJA', opis($o), $o['status'] === 400);
$o = $anon->zahtjev('GET', '/parkiralista/1');
scenarij('Detalji parkirališta s dostupnošću', '200, broj mjesta 8', opis($o) . ', mjesta ' . ($o['json']['data']['broj_mjesta'] ?? '-') . ', slobodno ' . ($o['json']['data']['slobodno_mjesta'] ?? '-'),
    $o['status'] === 200 && ($o['json']['data']['broj_mjesta'] ?? 0) === 8);

// ---------------- rezervacije ----------------
$dan = (new DateTimeImmutable('today'))->modify('+' . (5 + time() % 20) . ' days')->format('Y-m-d');
$o = $korisnik2->zahtjev('POST', '/rezervacije', []);
scenarij('API zahtjev s nevaljanim podacima (prazna rezervacija)', '400 VALIDACIJA (parkiraliste_id, pocetak, kraj)',
    opis($o) . ' (' . implode(', ', array_keys($o['json']['greska']['polja'] ?? [])) . ')', $o['status'] === 400);

$o = $korisnik2->zahtjev('POST', '/rezervacije', ['parkiraliste_id' => 1, 'tip' => 'elektricno', 'pocetak' => "{$dan}T10:00", 'kraj' => "{$dan}T12:00"]);
$rez = $o['json']['data'] ?? [];
scenarij('Rezervacija mjesta', '201, aktivna, električno mjesto, procjena 4,00 €',
    opis($o) . ', ' . ($rez['status'] ?? '-') . ', mjesto ' . ($rez['mjesto']['oznaka'] ?? '-') . ', ' . ($rez['procijenjena_cijena'] ?? '-'),
    $o['status'] === 201 && ($rez['mjesto']['tip'] ?? '') === 'elektricno' && ($rez['procijenjena_cijena'] ?? 0) == 4.0);

$o = $korisnik1->zahtjev('POST', '/rezervacije', ['parkiraliste_id' => 1, 'mjesto_id' => $rez['mjesto']['id'] ?? 7, 'pocetak' => "{$dan}T11:00", 'kraj' => "{$dan}T13:00"]);
scenarij('Preklapajuća rezervacija istog mjesta', '409 PREKLAPANJE', opis($o), $o['status'] === 409);

$o = $korisnik1->zahtjev('POST', '/rezervacije', ['parkiraliste_id' => 1, 'tip' => 'elektricno', 'pocetak' => "{$dan}T11:00", 'kraj' => "{$dan}T13:00"]);
scenarij('Rezervacija kad nema slobodnog mjesta traženog tipa', '409 NEMA_SLOBODNOG_MJESTA', opis($o), $o['status'] === 409);

$o = $korisnik1->zahtjev('POST', '/rezervacije', ['parkiraliste_id' => 2, 'pocetak' => "{$dan}T05:00", 'kraj' => "{$dan}T07:00"]);
scenarij('Rezervacija izvan radnog vremena (06:00–22:00)', '400 VALIDACIJA', opis($o) . ': ' . ($o['json']['greska']['polja']['pocetak'] ?? ''), $o['status'] === 400);

$o = $korisnik1->zahtjev('POST', '/rezervacije', ['parkiraliste_id' => 1, 'pocetak' => '2020-01-01T10:00', 'kraj' => '2020-01-01T11:00']);
scenarij('Rezervacija u prošlosti', '400 VALIDACIJA', opis($o), $o['status'] === 400);

$o = $korisnik1->zahtjev('GET', '/rezervacije/' . ($rez['id'] ?? 0));
scenarij('Korisnik dohvaća tuđu rezervaciju', '403 ZABRANJENO', opis($o), $o['status'] === 403);

$o = $korisnik1->zahtjev('GET', '/rezervacije?po_stranici=100');
$tude = array_filter($o['json']['data'] ?? [], static fn ($r) => ($r['korisnik']['id'] ?? 0) !== 4);
scenarij('Korisnik u popisu vidi samo svoje rezervacije', '200, sve rezervacije korisnika 4', opis($o) . ', tuđih: ' . count($tude), $o['status'] === 200 && $tude === []);

$o = $radnik1->zahtjev('GET', '/rezervacije?parkiraliste_id=1');
scenarij('Radnik pregledava rezervacije parkirališta', '200', opis($o) . ', ukupno ' . ($o['json']['meta']['ukupno'] ?? '-'), $o['status'] === 200);

$o = $korisnik2->zahtjev('POST', '/rezervacije/' . ($rez['id'] ?? 0) . '/otkazivanje');
scenarij('Otkazivanje vlastite rezervacije', '200, status otkazana', opis($o) . ', ' . ($o['json']['data']['status'] ?? '-'), $o['status'] === 200 && ($o['json']['data']['status'] ?? '') === 'otkazana');
$o = $korisnik2->zahtjev('POST', '/rezervacije/' . ($rez['id'] ?? 0) . '/otkazivanje');
scenarij('Ponovno otkazivanje', '409 NIJE_MOGUCE_OTKAZATI', opis($o), $o['status'] === 409);

// ---------------- ulaz, izlaz i obračun ----------------
$dost = $anon->zahtjev('GET', '/parkiralista/1/dostupnost?tip=standardno');
$mjesto = $dost['json']['data']['slobodna_mjesta'][0]['id'] ?? null;
$o = $korisnik1->zahtjev('POST', '/parkiranja', ['mjesto_id' => $mjesto, 'registracija' => 'ZG 9999-TT']);
scenarij('Korisnik pokušava evidentirati ulaz', '403 ZABRANJENO', opis($o), $o['status'] === 403);

$o = $radnik1->zahtjev('POST', '/parkiranja', ['mjesto_id' => $mjesto, 'registracija' => 'ZG 9999-TT', 'korisnik_id' => 4]);
$parkiranje = $o['json']['data'] ?? [];
scenarij('Evidencija ulaza vozila', '201, registracija ZG9999TT, cijena 2,00 €/h',
    opis($o) . ', ' . ($parkiranje['registracija'] ?? '-') . ', ' . ($parkiranje['cijena_po_satu'] ?? '-'),
    $o['status'] === 201 && ($parkiranje['registracija'] ?? '') === 'ZG9999TT');

$o = $radnik2->zahtjev('POST', '/parkiranja', ['mjesto_id' => $mjesto, 'registracija' => 'ZG8888TT']);
scenarij('Dvostruki ulaz na isto mjesto', '409 MJESTO_ZAUZETO', opis($o), $o['status'] === 409);

$o = $radnik1->zahtjev('POST', '/parkiranja/' . ($parkiranje['id'] ?? 0) . '/izlaz');
scenarij('Izlaz i automatski obračun (do 1 h = 1 sat)', '200, iznos 2,00 €', opis($o) . ', iznos ' . ($o['json']['data']['iznos'] ?? '-'),
    $o['status'] === 200 && ($o['json']['data']['iznos'] ?? null) == 2.0);
$o = $radnik1->zahtjev('POST', '/parkiranja/' . ($parkiranje['id'] ?? 0) . '/izlaz');
scenarij('Ponovni izlaz istog vozila', '409 VEC_EVIDENTIRAN_IZLAZ', opis($o), $o['status'] === 409);

$o = $korisnik1->zahtjev('GET', '/parkiranja/troskovi');
scenarij('Povijest troškova korisnika', '200, ukupno > 0', opis($o) . ', ukupno ' . ($o['json']['data']['ukupno'] ?? '-'), $o['status'] === 200 && ($o['json']['data']['ukupno'] ?? 0) > 0);
$o = $korisnik1->zahtjev('GET', '/parkiranja/troskovi?korisnik_id=5');
scenarij('Korisnik traži tuđe troškove', '403', opis($o), $o['status'] === 403);

// ---------------- deaktivacija usred sesije ----------------
$o = $korisnik2->zahtjev('GET', '/auth/ja');
$prije = $o['status'];
$admin->zahtjev('PATCH', '/korisnici/5', ['aktivan' => false]);
$o = $korisnik2->zahtjev('GET', '/rezervacije');
scenarij('Deaktivacija vrijedi i za otvorenu sesiju', 'prije 200, nakon deaktivacije 403 RACUN_DEAKTIVIRAN', "prije $prije, nakon " . opis($o),
    $prije === 200 && $o['status'] === 403);
$o = $admin->zahtjev('PATCH', '/korisnici/5', ['aktivan' => true]);
scenarij('Ponovna aktivacija korisnika', '200, aktivan true', opis($o), $o['status'] === 200 && ($o['json']['data']['aktivan'] ?? false) === true);

// ---------------- vanjski servis, statistika, dnevnik ----------------
$o = $anon->zahtjev('GET', '/parkiralista/1/vrijeme');
scenarij('Vremenska prognoza (Open-Meteo)', '200 s vremenom dohvata ili 503 ako servis nije dostupan',
    opis($o) . (isset($o['json']['data']) ? ', dohvaćeno ' . $o['json']['data']['dohvaceno'] . ($o['json']['data']['zastarjelo'] ? ' (zastarjelo)' : '') : ''),
    in_array($o['status'], [200, 503], true));
$o = $admin->zahtjev('GET', '/parkiralista/1/vrijeme?simuliraj=nedostupan');
scenarij('Simulirana nedostupnost vanjskog servisa', '200 zastarjelo=true (spremljeni podaci) ili 503; 403 ako demo način nije uključen',
    opis($o) . (isset($o['json']['data']) ? ', zastarjelo=' . json_encode($o['json']['data']['zastarjelo']) : ''),
    ($o['status'] === 200 && ($o['json']['data']['zastarjelo'] ?? false) === true) || in_array($o['status'], [503, 403], true));
$o = $admin->zahtjev('GET', '/parkiralista/1/vrijeme?simuliraj=neispravno');
scenarij('Simuliran odgovor bez potrebnih polja', '200 zastarjelo=true ili 503; 403 bez demo načina',
    opis($o), ($o['status'] === 200 && ($o['json']['data']['zastarjelo'] ?? false) === true) || in_array($o['status'], [503, 403], true));

foreach (['zauzetost', 'prihodi', 'potraznja'] as $vrsta) {
    $o = $admin->zahtjev('GET', "/statistika/$vrsta");
    scenarij("Statistika: $vrsta (administrator)", '200', opis($o), $o['status'] === 200);
}
$o = $radnik1->zahtjev('GET', '/statistika/prihodi');
scenarij('Radnik pokušava vidjeti statistiku', '403', opis($o), $o['status'] === 403);
$o = $admin->zahtjev('GET', '/dnevnik?entitet=korisnik');
scenarij('Dnevnik bilježi deaktivaciju i aktivaciju', '200, radnje deaktivacija i aktivacija', opis($o),
    $o['status'] === 200 && count(array_intersect(['deaktivacija', 'aktivacija'], array_column($o['json']['data'] ?? [], 'radnja'))) === 2);

// ---------------- odjava ----------------
$o = $korisnik1->zahtjev('POST', '/auth/odjava');
$nakon = $korisnik1->zahtjev('GET', '/auth/ja');
scenarij('Odjava', '204, zatim 401', $o['status'] . ', zatim ' . $nakon['status'], $o['status'] === 204 && $nakon['status'] === 401);

@unlink("$tmp/sp-zlo.png");
@unlink("$tmp/sp-velika.png");
@unlink("$tmp/sp-ok.png");

// ---------------- ispis ----------------
$prolaz = count(array_filter($rezultati, static fn ($r) => $r[3]));
echo "| # | Scenarij | Očekivani rezultat | Dobiveni rezultat | Prolaz |\n|---|---|---|---|---|\n";
foreach ($rezultati as $i => [$naziv, $ocekivano, $dobiveno, $uspjeh]) {
    $dobiveno = str_replace(['|', "\n"], ['\\|', ' '], mb_strimwidth($dobiveno, 0, 140, '…'));
    printf("| %d | %s | %s | %s | %s |\n", $i + 1, $naziv, $ocekivano, $dobiveno, $uspjeh ? 'da' : '**ne**');
}
fwrite(STDERR, sprintf("\nProšlo: %d / %d\n", $prolaz, count($rezultati)));
exit($prolaz === count($rezultati) ? 0 : 1);
