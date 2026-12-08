# Testiranje

Testirano 8. 12. 2026. na lokalnoj instalaciji: Windows 11, PHP 8.2.12 (XAMPP), MariaDB 10.4.32, ugrađeni PHP poslužitelj (`composer serve`). Baza je napravljena iz `schema.sql` i `seed.sql`.

Testiranje ima četiri dijela:

1. **Unit testovi (PHPUnit):** čista poslovna logika bez baze i mreže.
2. **Provjera JSON Scheme:** valjani i nevaljani primjer podataka.
3. **HTTP scenariji:** stvarni zahtjevi prema pokrenutom API-ju i bazi.
4. **Ručni scenariji frontenda:** provjera stranica u pregledniku, uz pokrenut backend i bazu (odjeljak 4).

## 1. Unit testovi

Pokretanje iz mape `backend`:

```
composer test
```

Rezultat: **44 testa, 77 provjera, svi prolaze.**

| Skupina | Što se provjerava | Testova |
|---|---|---|
| `ObracunTest` | Obračun parkiranja: svaki započeti sat, najmanje 1 sat, dnevni maksimum po 24 h, rad u centima. Uključuje granične slučajeve: 0, 60, 61 min, točno 24 h i 24 h + 1 min. | 15 |
| `RadnoVrijemeTest` | Termin unutar ili izvan radnog vremena, rad do 24:00, parkirališta otvorena cijeli dan, kraj prije početka | 6 |
| `ValidatorTest` | Skupljanje svih grešaka, lozinka dulja od 72 bajta, nepostojeći datumi, iznosi, zabranjena polja, registracija vozila | 9 |
| `HtmlSanitizerTest` | Uklanjanje `<script>`, `on*` događaja, `javascript:` poveznica, stilova i `iframe`-a | 5 |
| `JsonSchemaTest` | Valjana i nevaljana rezervacija, prazan objekt, status 400 | 5 |
| `VanjskiServisiTest` | Ispravan i neispravan odgovor Open-Meteo: nedostaju polja, nizovi različite duljine, poruka greške servisa | 4 |

## 2. JSON Schema

Sheme su u `backend/schemas/`, a primjeri u `backend/tests/schema/`. Pokretanje:

```
composer validate-schema
```

Dobiveni rezultat:

```
rezervacija-valjana.json prema rezervacija.schema.json: VALJANO
rezervacija-nevaljana.json prema rezervacija.schema.json: NEVALJANO
  - kraj: Polje je obavezno.
  - parkiraliste_id: Neispravan tip podatka (očekivano: integer).
  - mjesto_id: Vrijednost mora biti najmanje 1.
  - tip: Nedopuštena vrijednost.
  - pocetak: Neispravan format.
  - uloga: Nepoznato polje.
```

Iste sheme koristi i API. `POST /rezervacije` i `POST /auth/registracija` provjeravaju tijelo zahtjeva prema shemi i pri grešci vraćaju 400 s popisom polja (scenariji 2 i 49).

## 3. HTTP scenariji

Skripta `backend/tests/scenariji.php` šalje stvarne zahtjeve pokrenutom API-ju. Za svaki korak bilježi:

- status,
- kod greške,
- dio tijela odgovora,
- zaglavlja,

i uspoređuje ih s očekivanim rezultatom. Svaki korisnik ima svoju sesiju (kolačić i CSRF token), kao u pregledniku.

Pokretanje (backend mora raditi na `localhost:8000`):

```
cd backend
composer serve
# u drugom terminalu (PowerShell):
$env:SMARTPARK_TEST_LOZINKA = "<lozinka testnih računa>"
php tests/scenariji.php > rezultati.md
```

Lozinka testnih računa nije zapisana u repozitoriju, nego se predaje kroz varijablu okruženja. Skripta u bazi stvara testne podatke: novog korisnika, rezervaciju, parkiranje i privremenu obavijest. Zato se pokreće na lokalnoj bazi, ne na produkcijskoj.

Rezultat: **77 / 77 scenarija prolazi.**

| # | Scenarij | Očekivani rezultat | Dobiveni rezultat | Prolaz |
|---|---|---|---|---|
| 1 | Registracija s valjanim podacima | 201, uloga korisnik | 201, uloga korisnik | da |
| 2 | Registracija s nevaljanim podacima | 400 VALIDACIJA (ime, email, lozinka) | 400 VALIDACIJA (ime, email, lozinka) | da |
| 3 | Registracija već postojeće e-mail adrese | 409 EMAIL_ZAUZET | 409 EMAIL_ZAUZET | da |
| 4 | Registracija s poljem uloga=administrator | 201, uloga korisnik (polje se zanemaruje) | 201, uloga korisnik | da |
| 5 | Prijava s pogrešnom lozinkom | 401 POGRESNI_PODACI | 401 POGRESNI_PODACI | da |
| 6 | Prijava deaktiviranog korisnika | 403 RACUN_DEAKTIVIRAN | 403 RACUN_DEAKTIVIRAN | da |
| 7 | Prijava s ispravnom lozinkom (admin) | 200, uloga administrator | 200, uloga administrator | da |
| 8 | Prijava s ispravnom lozinkom (radnik1) | 200, uloga radnik | 200, uloga radnik | da |
| 9 | Prijava s ispravnom lozinkom (radnik2) | 200, uloga radnik | 200, uloga radnik | da |
| 10 | Prijava s ispravnom lozinkom (korisnik1) | 200, uloga korisnik | 200, uloga korisnik | da |
| 11 | Prijava s ispravnom lozinkom (korisnik2) | 200, uloga korisnik | 200, uloga korisnik | da |
| 12 | Dohvat vlastitog profila | 200 | 200 | da |
| 13 | Pristup administraciji bez prijave | 401 NIJE_PRIJAVLJEN | 401 NIJE_PRIJAVLJEN | da |
| 14 | Pristup administraciji kao korisnik | 403 ZABRANJENO | 403 ZABRANJENO | da |
| 15 | Korisnik pokušava promijeniti vlastitu ulogu (profil) | 400 VALIDACIJA | 400 VALIDACIJA | da |
| 16 | Korisnik pokušava promijeniti ulogu kroz administraciju | 403 ZABRANJENO | 403 ZABRANJENO | da |
| 17 | Uloga korisnika nakon pokušaja | korisnik | korisnik | da |
| 18 | Zahtjev bez CSRF tokena | 403 CSRF | 403 CSRF | da |
| 19 | Administrator pokušava deaktivirati sebe | 403 ZABRANJENO | 403 ZABRANJENO | da |
| 20 | Radnik mijenja tuđu obavijest | 403 ZABRANJENO | 403 ZABRANJENO | da |
| 21 | Javni dohvat neobjavljene obavijesti (nacrt iz seeda) | 404 NIJE_PRONADENO | 404 NIJE_PRONADENO | da |
| 22 | Javni dohvat povučene obavijesti | 404 NIJE_PRONADENO | 404 NIJE_PRONADENO | da |
| 23 | Javni popis sadrži samo objavljene obavijesti | 200, bez ID-jeva 8, 9, 10 | 200, 7 obavijesti | da |
| 24 | Pretraživanje bez pronađenih rezultata | 200, ukupno 0, prazan popis | 200, ukupno 0 | da |
| 25 | Filtriranje po kategoriji i straničenje | 200, kategorija 3, stranica 2 | 200, meta {"stranica":2,"po_stranici":1,"ukupno":2,"ukupno_stranica":2} | da |
| 26 | Stvaranje obavijesti (nacrt) | 201, status nacrt | 201, status nacrt | da |
| 27 | Sanitizacija HTML-a iz uređivača | bez &lt;script&gt; i onclick | `<p>Tekst <strong>obavijesti</strong></p>` | da |
| 28 | Javni dohvat novog nacrta | 404 | 404 NIJE_PRONADENO | da |
| 29 | Uređivanje vlastite obavijesti | 200, novi naslov | 200 | da |
| 30 | Prijenos nedopuštene datoteke (PHP kod s ekstenzijom .png) | 415 NEPODRZANI_TIP | 415 NEPODRZANI_TIP | da |
| 31 | Prijenos prevelike datoteke (2,2 MB) | 413 PREVELIKA_DATOTEKA | 413 PREVELIKA_DATOTEKA | da |
| 32 | Prijenos valjane slike (PNG) | 200, slika_url | 200, /api/v1/slike/06b595b3c8b79f4ed2ac6a194e1434f6.png | da |
| 33 | Javni dohvat slike neobjavljene obavijesti | 404 | 404 NIJE_PRONADENO | da |
| 34 | Autor dohvaća sliku svoje neobjavljene obavijesti | 200 image/png | 200 image/png | da |
| 35 | Zamjena slike (stara se briše) | 200 nova slika, stara 404 | 200, stara 404 | da |
| 36 | Objavljivanje obavijesti | 200, status objavljena, datum objave | 200, 2026-12-08T00:59:55+01:00 | da |
| 37 | Javni dohvat objavljene obavijesti i slike | 200 i 200 | 200 i 200 | da |
| 38 | Povlačenje obavijesti iz javnog prikaza | 200, zatim javno 404 | 200, javno 404 | da |
| 39 | Uklanjanje slike | 204 bez tijela | 204, tijelo 0 B | da |
| 40 | Brisanje obavijesti | 204 bez tijela i bez Content-Type | 204, tijelo 0 B, Content-Type nema | da |
| 41 | Dohvat obrisane obavijesti | 404 | 404 NIJE_PRONADENO | da |
| 42 | Brisanje kategorije koja ima obavijesti | 409 KATEGORIJA_U_UPORABI | 409 KATEGORIJA_U_UPORABI | da |
| 43 | Stvaranje i brisanje prazne kategorije | 201, zatim 204 | 201, 204 | da |
| 44 | Radnik pokušava stvoriti kategoriju | 403 | 403 ZABRANJENO | da |
| 45 | Popis parkirališta s filtrom grada | 200, 2 parkirališta u Zagrebu | 200, ukupno 2 | da |
| 46 | Dohvat nepostojećeg zapisa | 404 NIJE_PRONADENO | 404 NIJE_PRONADENO | da |
| 47 | Nevaljan parametar filtra | 400 VALIDACIJA | 400 VALIDACIJA | da |
| 48 | Detalji parkirališta s dostupnošću | 200, broj mjesta 8 | 200, mjesta 8, slobodno 7 | da |
| 49 | API zahtjev s nevaljanim podacima (prazna rezervacija) | 400 VALIDACIJA (parkiraliste_id, pocetak, kraj) | 400 VALIDACIJA (parkiraliste_id, pocetak, kraj) | da |
| 50 | Rezervacija mjesta | 201, aktivna, električno mjesto, procjena 4,00 € | 201, aktivna, mjesto A7, 4 | da |
| 51 | Preklapajuća rezervacija istog mjesta | 409 PREKLAPANJE | 409 PREKLAPANJE | da |
| 52 | Rezervacija kad nema slobodnog mjesta traženog tipa | 409 NEMA_SLOBODNOG_MJESTA | 409 NEMA_SLOBODNOG_MJESTA | da |
| 53 | Rezervacija izvan radnog vremena (06:00–22:00) | 400 VALIDACIJA | 400 VALIDACIJA: Termin je izvan radnog vremena parkirališta (06:00 – 22:00). | da |
| 54 | Rezervacija u prošlosti | 400 VALIDACIJA | 400 VALIDACIJA | da |
| 55 | Korisnik dohvaća tuđu rezervaciju | 403 ZABRANJENO | 403 ZABRANJENO | da |
| 56 | Korisnik u popisu vidi samo svoje rezervacije | 200, sve rezervacije korisnika 4 | 200, tuđih: 0 | da |
| 57 | Radnik pregledava rezervacije parkirališta | 200 | 200, ukupno 5 | da |
| 58 | Otkazivanje vlastite rezervacije | 200, status otkazana | 200, otkazana | da |
| 59 | Ponovno otkazivanje | 409 NIJE_MOGUCE_OTKAZATI | 409 NIJE_MOGUCE_OTKAZATI | da |
| 60 | Korisnik pokušava evidentirati ulaz | 403 ZABRANJENO | 403 ZABRANJENO | da |
| 61 | Evidencija ulaza vozila | 201, registracija ZG9999TT, cijena 2,00 €/h | 201, ZG9999TT, 2 | da |
| 62 | Dvostruki ulaz na isto mjesto | 409 MJESTO_ZAUZETO | 409 MJESTO_ZAUZETO | da |
| 63 | Izlaz i automatski obračun (do 1 h = 1 sat) | 200, iznos 2,00 € | 200, iznos 2 | da |
| 64 | Ponovni izlaz istog vozila | 409 VEC_EVIDENTIRAN_IZLAZ | 409 VEC_EVIDENTIRAN_IZLAZ | da |
| 65 | Povijest troškova korisnika | 200, ukupno > 0 | 200, ukupno 14.5 | da |
| 66 | Korisnik traži tuđe troškove | 403 | 403 ZABRANJENO | da |
| 67 | Deaktivacija vrijedi i za otvorenu sesiju | prije 200, nakon deaktivacije 403 RACUN_DEAKTIVIRAN | prije 200, nakon 403 RACUN_DEAKTIVIRAN | da |
| 68 | Ponovna aktivacija korisnika | 200, aktivan true | 200 | da |
| 69 | Vremenska prognoza (Open-Meteo) | 200 s vremenom dohvata ili 503 ako servis nije dostupan | 200, dohvaćeno 2026-12-08T00:59:07+01:00 | da |
| 70 | Simulirana nedostupnost vanjskog servisa | 200 zastarjelo=true (spremljeni podaci) ili 503; 403 ako demo način nije uključen | 403 ZABRANJENO | da |
| 71 | Simuliran odgovor bez potrebnih polja | 200 zastarjelo=true ili 503; 403 bez demo načina | 403 ZABRANJENO | da |
| 72 | Statistika: zauzetost (administrator) | 200 | 200 | da |
| 73 | Statistika: prihodi (administrator) | 200 | 200 | da |
| 74 | Statistika: potraznja (administrator) | 200 | 200 | da |
| 75 | Radnik pokušava vidjeti statistiku | 403 | 403 ZABRANJENO | da |
| 76 | Dnevnik bilježi deaktivaciju i aktivaciju | 200, radnje deaktivacija i aktivacija | 200 | da |
| 77 | Odjava | 204, zatim 401 | 204, zatim 401 | da |

### Kvar vanjskog servisa uz uključen demo način

Scenariji 70 i 71 pokrenuti su sa zadanom konfiguracijom, gdje je demo način isključen. Zato je simulacija kvara zabranjena (403). Stvarno ponašanje pri kvaru provjereno je ručno, uz `'app' => ['demo' => true]` u `config.local.php` i prijavu kao administrator:

| Zahtjev | Očekivani rezultat | Dobiveni rezultat |
|---|---|---|
| `GET /parkiralista/1/vrijeme?simuliraj=nedostupan` (u bazi postoji spremljena prognoza) | 200, zadnji spremljeni podaci, `zastarjelo: true` | 200, `zastarjelo: true`, `dohvaceno` = vrijeme zadnjeg uspješnog dohvata |
| `GET /parkiralista/1/vrijeme?simuliraj=neispravno` (odgovor bez potrebnih polja) | 200, spremljeni podaci, `zastarjelo: true` | 200, `zastarjelo: true` |
| `GET /parkiralista/3/vrijeme?simuliraj=nedostupan` (nema spremljene prognoze) | 503 SERVIS_NEDOSTUPAN | 503 SERVIS_NEDOSTUPAN, „Vremenska prognoza trenutno nije dostupna. Pokušajte kasnije.” |


### Greške pronađene testiranjem

U prvom pokretanju prošlo je 75 od 77 scenarija. Oba pada bila su stvarni nedostaci u kodu i ispravljeni su:

| Scenarij | Problem | Ispravak |
|---|---|---|
| 2: registracija s nevaljanim podacima | Neispravan e-mail nije bio prijavljen jer je shema provjeravala samo duljinu e-maila. Provjera prema shemi prekida obradu pa poslužiteljska provjera e-maila nije stigla doći na red. | U `registracija.schema.json` dodano `"format": "email"`, uz poruku „Neispravna e-mail adresa.” |
| 40: brisanje obavijesti | Odgovor 204 nije imao tijelo, ali je PHP sam dodao `Content-Type: text/html`. | Prije slanja odgovora 204 isključuje se `default_mimetype`. |

Usput je iz svih odgovora uklonjeno zaglavlje `X-Powered-By`, koje je otkrivalo verziju PHP-a.

### Ostale provjere

- Za vrijeme scenarija u `backend/storage/logs` nije zapisana nijedna greška poslužitelja (500).
- Ranija ručna provjera s namjerno pogrešnom lozinkom baze: API je vratio generičku poruku 500 bez SQL-a, putanja i lozinke. U logu se lozinka također ne pojavljuje, jer su argumenti iznimki isključeni (`zend.exception_ignore_args`).
- Nepoznata ruta vraća 404, a pogrešna metoda vraća 405 sa zaglavljem `Allow`. Neispravan JSON daje 400 NEISPRAVAN_JSON, a krivi `Content-Type` daje 415.

## 4. Ručni scenariji frontenda

Testirano u pregledniku na `http://localhost:5173`, uz backend na `localhost:8000` i bazu iz `seed.sql`. Prijava je kao jedan od testnih računa (`admin@example.test`, `radnik1@example.test`, `korisnik1@example.test`). Lozinka testnih računa nije zapisana u repozitoriju. Oznaka „da” u stupcu Prolaz znači da je dobiveni rezultat jednak očekivanom.

### 4.1 Javni dio (posjetitelj)

| # | Scenarij | Očekivani rezultat | Prolaz |
|---|---|---|---|
| F1 | Popis parkirališta s kartom | Prikazani popis i karta s markerom za svako parkiralište; klik na marker otvara naziv | da |
| F2 | Detalji parkirališta | Adresa, radno vrijeme, broj mjesta, cijena, karta s markerom | da |
| F3 | Vremenska prognoza na detaljima (Open-Meteo) | Prikazani temperatura, oborine, vjetar, vrijeme dohvata i izvor; drugi zahtjev unutar 30 min ima isto vrijeme dohvata (podaci iz baze) | da |
| F4 | Javni popis i detalji obavijesti | Prikazuju se samo objavljene obavijesti | da |
| F5 | Pretraga obavijesti bez rezultata | Poruka da nema rezultata | da |
| F6 | Otvaranje `/cms/obavijesti` bez prijave | Preusmjeravanje na prijavu; nakon prijave povratak na traženu stranicu | da |
| F7 | Registracija s nevaljanim podacima | Poruke uz polja (ime, e-mail, lozinka) | da |
| F8 | Prijava s pogrešnom lozinkom | Poruka da su podaci pogrešni, bez otkrivanja koji je podatak kriv | da |

### 4.2 Korisnik (`korisnik1`)

| # | Scenarij | Očekivani rezultat | Prolaz |
|---|---|---|---|
| F9 | Rezervacija s početkom u prošlosti | Poruka da početak mora biti u budućnosti | da |
| F10 | Rezervacija bez odabranog mjesta | „Odaberite parkirno mjesto.” | da |
| F11 | Rezervacija izvan radnog vremena parkirališta | Poruka da je termin izvan radnog vremena | da |
| F12 | Rezervacija valjanog termina | „Rezervacija je spremljena.”, procjena cijene prikazana prije slanja | da |
| F13 | Rezervacija zauzetog termina (preklapanje) | Poruka s poslužitelja (409), rezervacija se ne sprema | da |
| F14 | Moj račun: pregled rezervacija, povijesti i troškova | Prikazani rezervacije, parkiranja s iznosima i ukupni troškovi | da |
| F15 | Otkazivanje buduće rezervacije | Potvrda, zatim „Rezervacija je otkazana.”; gumb nestaje | da |
| F16 | Promjena imena i prezimena | „Podaci su spremljeni.”, novo ime odmah u zaglavlju | da |
| F17 | Promjena lozinke s pogrešnom trenutnom lozinkom | Poruka greške, lozinka nije promijenjena | da |
| F18 | Promjena lozinke s ispravnom trenutnom lozinkom, zatim ponovna promjena | „Lozinka je promijenjena.”; i druga promjena prolazi (osvježen CSRF token) | da |
| F19 | Otvaranje `/evidencija` kao korisnik | „Nemate ovlasti” | da |

### 4.3 Radnik (`radnik1`)

| # | Scenarij | Očekivani rezultat | Prolaz |
|---|---|---|---|
| F20 | Ulaz vozila bez registracije | Poruka o validaciji uz polje registracije | da |
| F21 | Ulaz vozila bez rezervacije na slobodno mjesto | „Ulaz vozila je evidentiran.”, vozilo u popisu vozila na parkiralištima | da |
| F22 | Izlaz vozila | Prikazan iznos za naplatu prema cjeniku (do 1 h = 1 sat); vozilo nestaje s popisa | da |
| F23 | Ulaz vozila s rezervacijom | Popis aktivnih rezervacija za odabir | da |
| F24 | CMS: nova obavijest (nacrt), uređivač teksta, slika, objava, povlačenje | Obavijest je javno vidljiva samo dok je objavljena; slika se može zamijeniti i ukloniti | da |
| F25 | CMS: brisanje obavijesti | Potvrda, zatim obavijest nestaje s popisa | da |
| F26 | Radnik otvara `/admin/parkiralista` | „Nemate ovlasti” | da |

### 4.4 Administrator (`admin`)

| # | Scenarij | Očekivani rezultat | Prolaz |
|---|---|---|---|
| F27 | Kategorije: brisanje kategorije s obavijestima | Poruka da je kategorija u uporabi (409), kategorija ostaje | da |
| F28 | Korisnici: promjena uloge i deaktivacija | Spremljeno; vlastiti račun se ne može deaktivirati | da |
| F29 | Statistika: zadano razdoblje (30 dana) | Najzauzetija parkirališta, prihodi, vršna razdoblja | da |
| F30 | Statistika: razdoblje bez podataka; „do” ranije od „od” | Poruka da nema podataka; poruka o neispravnom rasponu | da |
| F31 | Novo parkiralište s praznim poljima i s krajem radnog vremena prije početka | Poruke validacije uz polja | da |
| F32 | Novo parkiralište s valjanim podacima | Parkiralište stvoreno, otvara se stranica za uređivanje | da |
| F33 | Dodavanje mjesta; ponovno dodavanje iste oznake | „Mjesto je dodano.”; poruka da oznaka već postoji (409) | da |
| F34 | Deaktivacija i aktivacija mjesta | Stanje mjesta se mijenja | da |
| F35 | Dodavanje cjenika; dodavanje drugog cjenika s kasnijim početkom | Prethodnom cjeniku „Vrijedi do” postaje početak novog | da |
| F36 | Deaktivacija parkirališta bez vozila i rezervacija | Parkiralište nestaje iz javnog popisa, u administraciji piše „deaktivirano”; aktivacija ga vraća | da |
| F37 | Deaktivacija parkirališta s aktivnim rezervacijama ili vozilima | Poruka da se ne može deaktivirati (409 PARKIRALISTE_U_UPORABI) | da |
| F38 | Sve rezervacije: filtri status, parkiralište, datumi | Popis se sužava; filtri ostaju u adresi | da |
| F39 | Administrator otkazuje tuđu aktivnu rezervaciju | „Rezervacija je otkazana.”, zapis u dnevniku | da |
| F40 | Dnevnik aktivnosti s filtrom vrste zapisa | Vide se radnje (stvaranje parkirališta, cjenika, mjesta), od najnovije | da |

### 4.5 Prikaz na mobitelu

Stranice popisa, obrazaca i tablica provjerene su u širini 375 px: nema vodoravnog klizanja stranice, a široke tablice se klize unutar vlastitog okvira.

Stranice: `/racun`, `/parkiralista/1/rezervacija`, `/evidencija`, `/admin/statistika`, `/admin/parkiralista`, `/admin/rezervacije`, `/admin/dnevnik`.
