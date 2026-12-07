# SmartPark REST API (v1)

Vlastiti REST API SmartParka. Razmjenjuje podatke u **JSON** formatu, a sve rute počinju s `/api/v1`.

> Ovaj dokument je ugovor između backenda i frontenda. Ako se ruta ili oblik odgovora promijeni, mijenja se i ovaj dokument (u istom commitu).

## Sadržaj
1. [Pokretanje i povezivanje s frontendom](#1-pokretanje-i-povezivanje-s-frontendom)
2. [Opća pravila](#2-opća-pravila)
3. [Autentifikacija i CSRF](#3-autentifikacija-i-csrf)
4. [Prijava, registracija i profil](#4-prijava-registracija-i-profil)
5. [Parkirališta, mjesta i cjenici](#5-parkirališta-mjesta-i-cjenici)
6. [Vremenska prognoza (Open-Meteo)](#6-vremenska-prognoza-open-meteo)
7. [Rezervacije](#7-rezervacije)
8. [Ulaz, izlaz i obračun](#8-ulaz-izlaz-i-obračun)
9. [Obavijesti (javno)](#9-obavijesti-javno)
10. [Obavijesti – CMS](#10-obavijesti--cms)
11. [Kategorije](#11-kategorije)
12. [Administracija korisnika](#12-administracija-korisnika)
13. [Statistika](#13-statistika)
14. [Dnevnik aktivnosti](#14-dnevnik-aktivnosti)
15. [Pregled svih ruta](#15-pregled-svih-ruta)

---

## 1. Pokretanje i povezivanje s frontendom

Backend se u razvoju pokreće PHP-ovim ugrađenim poslužiteljem (XAMPP PHP 8.2):

```bash
php -S localhost:8000 -t backend/public backend/public/index.php
```

Frontend (Vite, `localhost:5173`) API poziva **preko proxyja**, pa su frontend i API za preglednik na istoj adresi. Zato kolačić sesije radi bez CORS-a. U `frontend/vite.config.ts`:

```ts
export default defineConfig({
  plugins: [react()],
  server: {
    proxy: { '/api': 'http://localhost:8000' },
  },
})
```

U kodu frontenda koriste se relativne putanje (`fetch('/api/v1/parkiralista')`). Kolačić se šalje automatski (`credentials: 'same-origin'` je zadana vrijednost).

## 2. Opća pravila

### Zaglavlja
- Svaki odgovor s tijelom ima `Content-Type: application/json; charset=utf-8`. Iznimka je `GET /slike/{datoteka}`, koji vraća sliku.
- Zahtjevi s tijelom šalju `Content-Type: application/json`. Iznimka je upload slike (`multipart/form-data`).
- Odgovor `204 No Content` **nema tijela**.

### Uspješan odgovor
Jedan zapis:
```json
{ "data": { "id": 1, "naziv": "Demo parkiralište Centar" } }
```

Popis sa straničenjem:
```json
{
  "data": [ { "id": 7 }, { "id": 6 } ],
  "meta": { "stranica": 1, "po_stranici": 5, "ukupno": 7, "ukupno_stranica": 2 }
}
```

### Greška
Svaka greška ima isti oblik. Polje `polja` postoji samo kod grešaka validacije.
```json
{
  "greska": {
    "kod": "VALIDACIJA",
    "poruka": "Neka polja nisu ispravno popunjena.",
    "polja": {
      "email": "E-mail adresa nije ispravna.",
      "lozinka": "Lozinka mora imati najmanje 8 znakova."
    }
  }
}
```
Poruke su na hrvatskom i mogu se prikazati korisniku. Nikad ne sadrže SQL, putanje datoteka ni tajne.

### Statusni kodovi i kodovi grešaka

| Status | `kod` | Kada |
|---|---|---|
| 200 | – | uspješan dohvat ili izmjena |
| 201 | – | zapis je stvoren |
| 204 | – | uspjeh bez tijela (odjava, brisanje, promjena lozinke) |
| 400 | `VALIDACIJA` | neispravna ili nedostajuća polja i parametri |
| 400 | `NEISPRAVAN_JSON` | tijelo nije valjan JSON objekt |
| 401 | `NIJE_PRIJAVLJEN` | ruta traži prijavu, a sesije nema ili je istekla |
| 401 | `POGRESNI_PODACI` | pogrešan e-mail ili lozinka |
| 403 | `RACUN_DEAKTIVIRAN` | račun je deaktiviran (pri prijavi ili u otvorenoj sesiji) |
| 403 | `ZABRANJENO` | korisnik nema ovlast za radnju ili zapis |
| 403 | `CSRF` | CSRF token nedostaje ili nije ispravan |
| 404 | `NIJE_PRONADENO` | zapis ne postoji ili nije javno dostupan |
| 405 | `METODA_NIJE_DOPUSTENA` | putanja postoji, ali ne za tu metodu |
| 409 | `SUKOB` (+ precizniji kod) | radnja je u sukobu sa stanjem podataka (vidi pojedine rute) |
| 413 | `PREVELIKA_DATOTEKA` | slika je veća od 2 MB |
| 415 | `NEPODRZANI_TIP` | slika nije JPEG, PNG ni WebP, ili tijelo nije JSON |
| 429 | `PREVISE_POKUSAJA` | previše neuspjelih prijava; pokušati kasnije |
| 500 | `GRESKA_POSLUZITELJA` | neočekivana greška (detalji su samo u logu poslužitelja) |
| 503 | `SERVIS_NEDOSTUPAN` | vanjski servis ne odgovara, a nema spremljenih podataka |

Precizniji kodovi za `409`: `EMAIL_ZAUZET`, `PREKLAPANJE`, `NEMA_SLOBODNOG_MJESTA`, `MJESTO_ZAUZETO`, `MJESTO_REZERVIRANO`, `VEC_EVIDENTIRAN_IZLAZ`, `KATEGORIJA_U_UPORABI`, `NIJE_MOGUCE_OTKAZATI`, `PARKIRALISTE_U_UPORABI`, `NEMA_CJENIKA`.

### Straničenje
Rute s popisom primaju `stranica` (zadano `1`) i `po_stranici` (zadano `10`, najviše `100`). Ako je `stranica` veća od zadnje, vraća se prazan `data`, a `meta` ostaje ispravan.

### Datumi, vremena i iznosi
- Datum i vrijeme u odgovorima su ISO 8601 s vremenskom zonom: `"2026-12-08T09:00:00+01:00"`. Vremenska zona je `Europe/Zagreb`.
- Na ulazu se prihvaća `"2026-12-08T09:00"` (vrijednost iz `<input type="datetime-local">`), sa sekundama ili bez njih. Vrijeme bez zone tumači se kao vrijeme u Zagrebu.
- Za filtre po datumu (`od`, `do`) koristi se `"2026-12-08"`. Granice su uključive.
- Radno vrijeme je `"HH:MM"`. `"24:00"` znači do kraja dana.
- Iznosi su JSON brojevi u eurima (`2.5`). Formatira ih frontend.

### Uloge
| Uloga | Ovlasti |
|---|---|
| posjetitelj (bez prijave) | parkirališta, dostupnost, cjenici, prognoza, objavljene obavijesti, kategorije, registracija i prijava |
| `korisnik` | sve navedeno + vlastiti profil, rezervacije, povijest parkiranja i troškovi |
| `radnik` | sve navedeno + pregled svih rezervacija i parkiranja, evidencija ulaza i izlaza, **vlastite** obavijesti (izrada, uređivanje, objava, povlačenje, brisanje, slika) |
| `administrator` | sve: parkirališta, mjesta, cjenici, sve rezervacije i obavijesti, kategorije, korisnici i uloge, statistika, dnevnik |

Ovlasti se uvijek provjeravaju na poslužitelju. Skrivanje gumba na frontendu služi samo za lakše korištenje.

---

## 3. Autentifikacija i CSRF

Autentifikacija koristi PHP sesiju u kolačiću `SMARTPARK_SID` (`HttpOnly`, `SameSite=Lax`, `Secure` na HTTPS-u).

**Svaki zahtjev koji mijenja podatke** (`POST`, `PUT`, `PATCH`, `DELETE`), uključujući prijavu i registraciju, mora imati zaglavlje:

```
X-CSRF-Token: <token>
```

Tijek:
1. Pri pokretanju aplikacije: `GET /api/v1/auth/csrf`. Token spremiti u memoriju (ne u `localStorage`).
2. Nakon uspješne prijave, odjave ili promjene lozinke poslužitelj izdaje **novi** token u odgovoru (`csrf_token`). Kod `204` odgovora novi token treba ponovno dohvatiti s `GET /auth/csrf`.
3. Ako dođe `403` s kodom `CSRF`, ponovno dohvatiti token i jednom ponoviti zahtjev.

Prijava se provjerava pri **svakom** zahtjevu. Ako administrator deaktivira račun ili promijeni ulogu, to vrijedi odmah, i u već otvorenoj sesiji. Deaktivirani korisnik na sljedećem zahtjevu dobiva `403 RACUN_DEAKTIVIRAN`, a sesija mu se briše.

### `GET /auth/csrf`
Ovlast: svi.

Odgovor `200`:
```json
{ "data": { "csrf_token": "3f9c1a0e5b7d4c2a9e8f1b6d0c4a7e2f3b5d8c1a9e0f2b4d6c8a1e3f5b7d9c0a" } }
```

---

## 4. Prijava, registracija i profil

Objekt **korisnik** (vlastiti):
```json
{
  "id": 4,
  "ime": "Karlo",
  "prezime": "Korisnik",
  "email": "korisnik1@example.test",
  "uloga": "korisnik",
  "aktivan": true,
  "stvoreno": "2026-12-01T20:00:00+01:00"
}
```

### `POST /auth/registracija`
Ovlast: svi (CSRF). Novi račun **uvijek** dobiva ulogu `korisnik`. Polje `uloga` u zahtjevu se zanemaruje. Registracija ne prijavljuje korisnika automatski.

Zahtjev:
```json
{ "ime": "Iva", "prezime": "Ivić", "email": "iva@example.test", "lozinka": "TajnaLozinka1" }
```
Pravila: `ime` i `prezime` imaju 1–60 znakova; `email` je ispravna adresa do 190 znakova i ne razlikuje velika i mala slova; `lozinka` ima 8–72 bajta.

Odgovor `201`: `{ "data": { ...korisnik } }`

Greške: `400 VALIDACIJA`, `403 CSRF`, `409 EMAIL_ZAUZET`.

### `POST /auth/prijava`
Ovlast: svi (CSRF). Nakon uspjeha poslužitelj obnavlja ID sesije.

Zahtjev:
```json
{ "email": "korisnik1@example.test", "lozinka": "********" }
```
Odgovor `200`:
```json
{ "data": { "korisnik": { "id": 4, "ime": "Karlo", "prezime": "Korisnik", "email": "korisnik1@example.test", "uloga": "korisnik", "aktivan": true, "stvoreno": "2026-12-01T20:00:00+01:00" }, "csrf_token": "novi-token" } }
```
Greške: `400 VALIDACIJA`, `401 POGRESNI_PODACI` (ista poruka za nepostojeći e-mail i pogrešnu lozinku), `403 RACUN_DEAKTIVIRAN`, `403 CSRF`, `429 PREVISE_POKUSAJA` (nakon 5 neuspjelih pokušaja za isti e-mail unutar 15 minuta).

### `POST /auth/odjava`
Ovlast: prijavljeni (CSRF). Briše sesiju i kolačić. Odgovor `204`.

### `GET /auth/ja`
Ovlast: prijavljeni. Vraća trenutno prijavljenog korisnika. Frontend ga poziva pri pokretanju kako bi znao je li korisnik prijavljen.

Odgovor `200`: `{ "data": { ...korisnik } }`. Greške: `401 NIJE_PRIJAVLJEN`, `403 RACUN_DEAKTIVIRAN`.

### `PATCH /profil`
Ovlast: prijavljeni (CSRF). Mijenja vlastito ime i prezime. Uloga, aktivnost i e-mail se ovdje ne mogu mijenjati; ta polja u zahtjevu se odbijaju s `400`.

Zahtjev: `{ "ime": "Karlo", "prezime": "Karlić" }`. Oba polja su opcionalna, ali barem jedno mora postojati.

Odgovor `200`: `{ "data": { ...korisnik } }`. Greške: `400`, `401`, `403`.

### `PUT /profil/lozinka`
Ovlast: prijavljeni (CSRF).

Zahtjev: `{ "trenutna_lozinka": "********", "nova_lozinka": "NovaLozinka123" }`

Odgovor `204`. Sesija dobiva novi ID, pa CSRF token treba ponovno dohvatiti.

Greške: `400 VALIDACIJA` (i kad je trenutna lozinka pogrešna: `polja.trenutna_lozinka`), `401`, `403`.

---

## 5. Parkirališta, mjesta i cjenici

Objekt **parkiralište**:
```json
{
  "id": 2,
  "naziv": "Demo parkiralište Kolodvor",
  "adresa": "Trg kralja Tomislava 12",
  "grad": "Zagreb",
  "geografska_sirina": 45.8049,
  "geografska_duzina": 15.9786,
  "radi_od": "06:00",
  "radi_do": "22:00",
  "otvoreno_sada": true,
  "broj_mjesta": 6,
  "slobodno_mjesta": 4,
  "cijena_po_satu": 1.5,
  "dnevni_maksimum": 10.0,
  "aktivno": true
}
```
- `broj_mjesta` je broj aktivnih mjesta.
- `slobodno_mjesta` je **simulacija iz podataka u bazi**: aktivna mjesta − vozila koja su trenutno na parkiralištu − rezervacije koje su upravo u tijeku.
- `cijena_po_satu` i `dnevni_maksimum` dolaze iz cjenika koji trenutno vrijedi. Ako ga nema, oba su `null`.

### `GET /parkiralista`
Ovlast: svi.

| Parametar | Tip | Opis |
|---|---|---|
| `pretraga` | string | traži u nazivu i adresi |
| `grad` | string | točan naziv grada |
| `tip` | `standardno` \| `invalidsko` \| `elektricno` | samo parkirališta koja imaju aktivno mjesto tog tipa |
| `otvoreno` | `1` | samo parkirališta koja su trenutno otvorena |
| `slobodno` | `1` | samo parkirališta koja trenutno imaju barem jedno slobodno mjesto |
| `stranica`, `po_stranici` | int | straničenje (za kartu poslati `po_stranici=100`) |
| `sva` | `1` | **samo administrator**: uključuje i deaktivirana parkirališta |

Primjer: `GET /api/v1/parkiralista?grad=Zagreb&po_stranici=100`

Odgovor `200`: `{ "data": [ ...parkiralište ], "meta": { ... } }`. Ako nema rezultata, `data` je `[]` (nije 404). Greške: `400 VALIDACIJA` (npr. nepoznat `tip`).

### `GET /parkiralista/gradovi`
Ovlast: svi. Popis gradova s aktivnim parkiralištima, za padajući izbornik.

Odgovor `200`: `{ "data": ["Sisak", "Zagreb"] }`

### `GET /parkiralista/{id}`
Ovlast: svi (deaktivirano parkiralište vidi samo administrator).

Odgovor `200`: parkiralište proširenom poljem `po_tipu` i podacima o geokodiranju:
```json
{
  "data": {
    "id": 1,
    "naziv": "Demo parkiralište Centar",
    "adresa": "Ilica 1",
    "grad": "Zagreb",
    "geografska_sirina": 45.8131,
    "geografska_duzina": 15.9747,
    "radi_od": "00:00",
    "radi_do": "24:00",
    "otvoreno_sada": true,
    "broj_mjesta": 8,
    "slobodno_mjesta": 7,
    "cijena_po_satu": 2.0,
    "dnevni_maksimum": 14.0,
    "aktivno": true,
    "po_tipu": {
      "standardno": { "ukupno": 6, "slobodno": 5 },
      "elektricno": { "ukupno": 1, "slobodno": 1 },
      "invalidsko": { "ukupno": 1, "slobodno": 1 }
    },
    "geokodirano": null
  }
}
```
`geokodirano` je vrijeme zadnjeg uspješnog dohvata koordinata s Nominatima, ili `null` ako su koordinate unesene ručno. Greške: `404 NIJE_PRONADENO`.

### `GET /parkiralista/{id}/mjesta`
Ovlast: svi. Popis mjesta s trenutnim stanjem.

```json
{
  "data": [
    { "id": 1, "oznaka": "A1", "tip": "standardno", "aktivno": true, "stanje": "slobodno" },
    { "id": 5, "oznaka": "A5", "tip": "standardno", "aktivno": true, "stanje": "zauzeto" },
    { "id": 3, "oznaka": "A3", "tip": "standardno", "aktivno": true, "stanje": "rezervirano" }
  ]
}
```
`stanje` je `slobodno`, `zauzeto` (vozilo je na mjestu), `rezervirano` (rezervacija je upravo u tijeku) ili `neaktivno`. Neaktivna mjesta vidi samo administrator. Greške: `404`.

### `GET /parkiralista/{id}/dostupnost`
Ovlast: svi. Dostupnost za zadani termin. Frontend je koristi prije rezervacije.

| Parametar | Opis |
|---|---|
| `od`, `do` | početak i kraj termina (`2026-12-10T09:00`). Bez njih se gleda trenutno stanje. |
| `tip` | opcionalno, samo mjesta tog tipa |

Odgovor `200`:
```json
{
  "data": {
    "parkiraliste_id": 1,
    "od": "2026-12-10T09:00:00+01:00",
    "do": "2026-12-10T11:00:00+01:00",
    "unutar_radnog_vremena": true,
    "ukupno": 8,
    "slobodno": 7,
    "po_tipu": { "standardno": { "ukupno": 6, "slobodno": 5 }, "elektricno": { "ukupno": 1, "slobodno": 1 }, "invalidsko": { "ukupno": 1, "slobodno": 1 } },
    "slobodna_mjesta": [ { "id": 1, "oznaka": "A1", "tip": "standardno" } ],
    "procijenjena_cijena": 4.0
  }
}
```
Greške: `400 VALIDACIJA` (`do` nije nakon `od`), `404`.

### `GET /parkiralista/{id}/cjenici`
Ovlast: svi. Svi cjenici, od najnovijeg prema starijima.

```json
{
  "data": [
    { "id": 2, "cijena_po_satu": 2.0, "dnevni_maksimum": 14.0, "vrijedi_od": "2026-01-01T00:00:00+01:00", "vrijedi_do": null, "vazeci": true },
    { "id": 1, "cijena_po_satu": 1.6, "dnevni_maksimum": 12.0, "vrijedi_od": "2025-01-01T00:00:00+01:00", "vrijedi_do": "2026-01-01T00:00:00+01:00", "vazeci": false }
  ]
}
```

### `POST /parkiralista`
Ovlast: administrator (CSRF). Ako koordinate nisu poslane, poslužitelj ih dohvaća s **Nominatima** iz adrese i grada.

Zahtjev:
```json
{ "naziv": "Parkiralište Jarun", "adresa": "Aleja Matije Ljubeka 1", "grad": "Zagreb", "radi_od": "06:00", "radi_do": "23:00" }
```
Opcionalno: `geografska_sirina` (−90 do 90) i `geografska_duzina` (−180 do 180), uvijek oboje zajedno.

Odgovor `201`: `{ "data": { ...parkiralište }, "geokodiranje": { "uspjeh": true, "poruka": null } }`

Ako Nominatim ne odgovori ili ne nađe adresu, parkiralište se **ipak stvara**, bez koordinata:
```json
"geokodiranje": { "uspjeh": false, "poruka": "Servis za geokodiranje trenutno nije dostupan. Koordinate možete unijeti ručno." }
```
Greške: `400 VALIDACIJA` (npr. `radi_do` nije nakon `radi_od`), `401`, `403`.

### `PATCH /parkiralista/{id}`
Ovlast: administrator (CSRF). Bilo koje polje iz `POST`-a, plus `aktivno` (bool). Ako se promijene adresa ili grad bez novih koordinata, adresa se ponovno geokodira (polje `geokodiranje` u odgovoru).

Odgovor `200`. Greške: `400`, `401`, `403`, `404`, `409 PARKIRALISTE_U_UPORABI` (deaktivacija dok ima vozila ili aktivnih budućih rezervacija).

### `DELETE /parkiralista/{id}`
Ovlast: administrator (CSRF). Parkiralište se **deaktivira** i nestaje iz javnog prikaza. Ne briše se, jer povijest parkiranja i obračuna mora ostati sačuvana. Odgovor `204`.

Greške: `401`, `403`, `404`, `409 PARKIRALISTE_U_UPORABI`.

### `POST /parkiralista/{id}/geokodiraj`
Ovlast: administrator (CSRF). Ponovno dohvaća koordinate s Nominatima.

Odgovor `200`: `{ "data": { ...parkiralište }, "geokodiranje": { "uspjeh": true, "poruka": null } }`. Greške: `401`, `403`, `404`, `503 SERVIS_NEDOSTUPAN`.

### `POST /parkiralista/{id}/mjesta`
Ovlast: administrator (CSRF).

Zahtjev: `{ "oznaka": "A9", "tip": "elektricno" }` (`oznaka` ima 1–20 znakova i jedinstvena je unutar parkirališta).

Odgovor `201`: `{ "data": { "id": 20, "oznaka": "A9", "tip": "elektricno", "aktivno": true, "stanje": "slobodno" } }`. Greške: `400`, `401`, `403`, `404`, `409 SUKOB` (oznaka već postoji).

### `PATCH /mjesta/{id}`
Ovlast: administrator (CSRF). Polja: `oznaka`, `tip`, `aktivno`.

Odgovor `200`. Greške: `400`, `401`, `403`, `404`, `409 MJESTO_ZAUZETO` (deaktivacija mjesta na kojem je vozilo ili koje ima aktivnu buduću rezervaciju).

### `POST /parkiralista/{id}/cjenici`
Ovlast: administrator (CSRF). Dodaje novi cjenik. U **transakciji** se dosadašnjem otvorenom cjeniku postavlja `vrijedi_do` na `vrijedi_od` novog cjenika.

Zahtjev: `{ "cijena_po_satu": 2.2, "dnevni_maksimum": 15.0, "vrijedi_od": "2027-01-01T00:00" }`

Pravila: cijene su ≥ 0; `dnevni_maksimum` smije biti `null`; `vrijedi_od` mora biti nakon početka svih postojećih cjenika tog parkirališta.

Odgovor `201`: `{ "data": { ...cjenik } }`. Greške: `400`, `401`, `403`, `404`.

---

## 6. Vremenska prognoza (Open-Meteo)

### `GET /parkiralista/{id}/vrijeme`
Ovlast: svi. Prognoza za lokaciju parkirališta. Odgovor Open-Meteo servisa sprema se u bazu na **30 minuta**, pa se servis ne poziva pri svakom učitavanju stranice.

Odgovor `200`:
```json
{
  "data": {
    "parkiraliste_id": 1,
    "dohvaceno": "2026-12-08T10:15:00+01:00",
    "zastarjelo": false,
    "trenutno": { "temperatura": 3.4, "oborine": 0.0, "vjetar": 11.2, "sifra_vremena": 3, "opis": "Oblačno" },
    "po_satima": [
      { "vrijeme": "2026-12-08T11:00:00+01:00", "temperatura": 4.1, "vjerojatnost_oborina": 10, "sifra_vremena": 3, "opis": "Oblačno" }
    ],
    "izvor": "Open-Meteo.com"
  }
}
```
- `po_satima` sadrži sljedećih 12 sati.
- `dohvaceno` je vrijeme **zadnjeg uspješnog dohvata**. Treba ga prikazati korisniku.
- `zastarjelo: true` znači da servis trenutno ne odgovara ili je vratio neispravne podatke, pa se prikazuju zadnji spremljeni podaci. Frontend tada treba ispisati napomenu, npr. „Prognoza nije osvježena, podaci od 10:15“.

Greške: `404` (parkiralište ne postoji ili nema koordinate), `503 SERVIS_NEDOSTUPAN` (servis ne odgovara, a spremljenih podataka nema).

Za demonstraciju kvara administrator može dodati `?simuliraj=nedostupan` ili `?simuliraj=neispravno`, ali samo kad je u konfiguraciji uključen demo način.

---

## 7. Rezervacije

Objekt **rezervacija**:
```json
{
  "id": 4,
  "korisnik": { "id": 4, "ime": "Karlo", "prezime": "Korisnik" },
  "parkiraliste": { "id": 1, "naziv": "Demo parkiralište Centar" },
  "mjesto": { "id": 3, "oznaka": "A3", "tip": "standardno" },
  "pocetak": "2026-12-09T09:00:00+01:00",
  "kraj": "2026-12-09T11:00:00+01:00",
  "status": "aktivna",
  "procijenjena_cijena": 4.0,
  "moze_se_otkazati": true,
  "stvoreno": "2026-12-08T10:00:00+01:00"
}
```
`status`: `aktivna`, `otkazana`, `iskoristena` (vozilo je ušlo) ili `istekla` (termin je prošao bez ulaza; poslužitelj to postavlja sam).

### `GET /rezervacije`
Ovlast: prijavljeni. `korisnik` vidi **samo svoje** rezervacije, `radnik` i `administrator` vide sve.

| Parametar | Opis |
|---|---|
| `status` | `aktivna` \| `otkazana` \| `iskoristena` \| `istekla` |
| `parkiraliste_id` | int |
| `od`, `do` | datum (`2026-12-08`), filtrira po početku termina |
| `korisnik_id` | samo radnik i administrator |
| `stranica`, `po_stranici` | straničenje |

Redoslijed je po početku, od najnovijeg. Odgovor `200` je popis sa straničenjem. Greške: `400`, `401`.

### `GET /rezervacije/{id}`
Ovlast: vlasnik, radnik, administrator. Greške: `401`, `403 ZABRANJENO` (tuđa rezervacija), `404`.

### `POST /rezervacije`
Ovlast: prijavljeni (CSRF). Rezervacija se stvara u **transakciji** u kojoj se zaključava mjesto, pa dva istodobna zahtjeva ne mogu rezervirati isto mjesto u istom terminu.

Zahtjev s odabranim mjestom:
```json
{ "parkiraliste_id": 1, "mjesto_id": 3, "pocetak": "2026-12-09T09:00", "kraj": "2026-12-09T11:00" }
```
Zahtjev bez mjesta (poslužitelj dodjeljuje prvo slobodno mjesto, po želji zadanog tipa):
```json
{ "parkiraliste_id": 1, "tip": "elektricno", "pocetak": "2026-12-09T09:00", "kraj": "2026-12-09T11:00" }
```
Pravila (provjera na poslužitelju i JSON Schema `backend/schemas/rezervacija.schema.json`):
- `pocetak` je u budućnosti i najviše 30 dana unaprijed; `kraj` je nakon `pocetak`; trajanje je od 30 minuta do 24 sata;
- termin je unutar radnog vremena parkirališta, unutar istog dana (osim za parkirališta koja rade 00:00–24:00);
- parkiralište i mjesto su aktivni, a mjesto pripada tom parkiralištu;
- mjesto nema drugu aktivnu rezervaciju koja se preklapa s terminom;
- korisnik nema drugu vlastitu aktivnu rezervaciju koja se preklapa s terminom.

Odgovor `201`: `{ "data": { ...rezervacija } }`

Greške: `400 VALIDACIJA` (npr. `polja.pocetak: "Termin je izvan radnog vremena (06:00 – 22:00)."`), `401`, `403 CSRF`, `404` (parkiralište ili mjesto), `409 PREKLAPANJE`, `409 NEMA_SLOBODNOG_MJESTA`.

### `POST /rezervacije/{id}/otkazivanje`
Ovlast (CSRF): vlasnik može otkazati vlastitu aktivnu rezervaciju **prije početka**; administrator može otkazati bilo koju aktivnu rezervaciju (zapisuje se u dnevnik).

Odgovor `200`: `{ "data": { ...rezervacija, "status": "otkazana" } }`. Greške: `401`, `403`, `404`, `409 NIJE_MOGUCE_OTKAZATI`.

---

## 8. Ulaz, izlaz i obračun

Objekt **parkiranje**:
```json
{
  "id": 1,
  "rezervacija_id": 1,
  "korisnik": { "id": 4, "ime": "Karlo", "prezime": "Korisnik" },
  "parkiraliste": { "id": 1, "naziv": "Demo parkiralište Centar" },
  "mjesto": { "id": 1, "oznaka": "A1" },
  "registracija": "ZG1001TT",
  "ulaz": "2026-12-02T08:10:00+01:00",
  "izlaz": "2026-12-02T09:50:00+01:00",
  "trajanje_min": 100,
  "cijena_po_satu": 2.0,
  "dnevni_maksimum": 14.0,
  "iznos": 4.0,
  "trenutni_iznos": null,
  "evidentirao": { "id": 2, "ime": "Rino", "prezime": "Radnik" }
}
```
- Dok je vozilo na parkiralištu, `izlaz` i `iznos` su `null`, a `trenutni_iznos` je iznos koji bi se naplatio pri izlasku u tom trenutku.
- `korisnik` je `null` kad vozilo nije povezano s korisničkim računom.

**Pravilo obračuna:** naplaćuje se svaki započeti sat (najmanje jedan sat) po cijeni iz cjenika važećeg pri ulazu. Svaka puna 24 sata naplaćuju se najviše dnevnim maksimumom, a ostatak se računa po satu i također je ograničen dnevnim maksimumom.

Primjer: 100 min uz 2,00 €/h → 2 sata → 4,00 €. 540 min → 9 sati = 18,00 €, ali dnevni maksimum je 14,00 €, pa je iznos 14,00 €.

### `GET /parkiranja`
Ovlast: prijavljeni. `korisnik` vidi **svoju** povijest, a `radnik` i `administrator` sva parkiranja.

| Parametar | Opis |
|---|---|
| `stanje` | `aktivno` (vozilo je na parkiralištu) \| `zavrseno` |
| `parkiraliste_id` | int |
| `od`, `do` | datum ulaza |
| `registracija` | samo radnik i administrator, djelomično podudaranje |
| `korisnik_id` | samo radnik i administrator |
| `stranica`, `po_stranici` | straničenje |

Odgovor `200`: popis sa straničenjem. `meta` dodatno ima `ukupni_iznos`, zbroj iznosa svih filtriranih završenih parkiranja.

### `GET /parkiranja/troskovi`
Ovlast: prijavljeni. Vlastiti troškovi po mjesecima. Administrator može dodati `?korisnik_id=4`.

```json
{
  "data": {
    "ukupno": 26.0,
    "broj_parkiranja": 4,
    "po_mjesecima": [ { "mjesec": "2026-12", "broj_parkiranja": 4, "iznos": 26.0 } ]
  }
}
```

### `POST /parkiranja` – ulaz
Ovlast: radnik, administrator (CSRF). Ulaz se zapisuje u **transakciji**.

Zahtjev za vozilo s rezervacijom:
```json
{ "rezervacija_id": 4, "registracija": "ZG1234AB" }
```
Zahtjev za vozilo bez rezervacije:
```json
{ "mjesto_id": 6, "registracija": "ZG 1234-AB", "korisnik_id": null }
```
Pravila:
- `registracija` ima 2–15 slova i brojeva; razmaci i crtice se uklanjaju, a slova pretvaraju u velika;
- s rezervacijom: rezervacija mora biti `aktivna`, a trenutak ulaza unutar termina (najviše 15 minuta prije početka). Mjesto i korisnik preuzimaju se iz rezervacije, a rezervacija postaje `iskoristena`;
- bez rezervacije: mjesto ne smije imati tuđu rezervaciju koja je upravo u tijeku;
- parkiralište mora biti otvoreno i imati važeći cjenik. Cijena se prepisuje u zapis parkiranja, pa kasnija promjena cjenika ne mijenja obračun.

Odgovor `201`: `{ "data": { ...parkiranje } }`

Greške: `400 VALIDACIJA`, `401`, `403`, `404`, `409 MJESTO_ZAUZETO` (na mjestu je već vozilo), `409 MJESTO_REZERVIRANO`, `409 NEMA_CJENIKA`.

### `POST /parkiranja/{id}/izlaz` – izlaz i obračun
Ovlast: radnik, administrator (CSRF). Tijelo nije potrebno. U transakciji se zapisuju vrijeme izlaza i izračunati iznos.

Odgovor `200`: `{ "data": { ...parkiranje s izlazom i iznosom } }`. Greške: `401`, `403`, `404`, `409 VEC_EVIDENTIRAN_IZLAZ`.

---

## 9. Obavijesti (javno)

Javne rute vraćaju **samo objavljene** obavijesti. Nacrt ili povučena obavijest daje `404`, kao da ne postoji.

Objekt **obavijest**:
```json
{
  "id": 1,
  "naslov": "Radovi na ulazu u Centar",
  "sazetak": "Ulaz je privremeno sužen.",
  "sadrzaj": "<p>Zbog radova je ulaz <strong>privremeno sužen</strong>.</p>",
  "kategorija": { "id": 1, "naziv": "Radovi" },
  "autor": "Rino Radnik",
  "parkiraliste": { "id": 1, "naziv": "Demo parkiralište Centar" },
  "objavljeno": "2026-12-01T20:00:00+01:00",
  "azurirano": "2026-12-01T20:00:00+01:00",
  "slika_url": "/api/v1/slike/9f2c4e1a7b3d5f60.jpg"
}
```
`sadrzaj` je HTML koji je poslužitelj već sanitizirao (dopuštene oznake su navedene u odjeljku 10). `parkiraliste` i `slika_url` mogu biti `null`.

### `GET /obavijesti`
Ovlast: svi.

| Parametar | Opis |
|---|---|
| `pretraga` | traži u naslovu, sažetku i sadržaju |
| `kategorija_id` | int |
| `parkiraliste_id` | int |
| `stranica`, `po_stranici` | straničenje (frontend koristi `po_stranici=5`) |

Redoslijed je po datumu objave, od najnovijeg. Primjer: `GET /api/v1/obavijesti?pretraga=cjenik&kategorija_id=3&stranica=1&po_stranici=5`

Odgovor `200`: `{ "data": [ ...obavijest ], "meta": { "stranica": 1, "po_stranici": 5, "ukupno": 2, "ukupno_stranica": 1 } }`

### `GET /obavijesti/{id}`
Ovlast: svi. Greške: `404 NIJE_PRONADENO` (ne postoji ili nije objavljena).

### `GET /slike/{datoteka}`
Ovlast: svi za slike objavljenih obavijesti. Za slike neobjavljenih obavijesti samo autor i administrator, ostali dobivaju `404`. Vraća sliku s pravim `Content-Type` (`image/jpeg`, `image/png` ili `image/webp`). Slike se čuvaju izvan javne mape i nikad se ne izvršavaju.

---

## 10. Obavijesti – CMS

CMS rute koriste radnik (samo **vlastite** obavijesti) i administrator (sve). CMS objekt obavijesti proširuje javni ovim poljima:
```json
{ "status": "nacrt", "autor_id": 2, "kategorija_id": 1, "parkiraliste_id": 1, "stvoreno": "2026-12-08T09:00:00+01:00", "objavljeno": null }
```

**Sanitizacija HTML-a:** `sadrzaj` iz uređivača obogaćenog teksta prolazi kroz HTMLPurifier. Dopušteni su `p, br, strong, b, em, i, u, s, ul, ol, li, h2, h3, h4, blockquote` i `a[href]` (samo poveznice `http`, `https` i `mailto`). Sve ostalo se uklanja: `script`, `style`, `on*` atributi, `javascript:` poveznice. Odgovor vraća sanitizirani sadržaj.

### `GET /cms/obavijesti`
Ovlast: radnik (vlastite), administrator (sve).

Parametri: `status` (`nacrt` \| `objavljena` \| `povucena`), `pretraga`, `kategorija_id`, `autor_id` (samo administrator), `stranica`, `po_stranici`. Redoslijed je po zadnjoj izmjeni.

### `GET /cms/obavijesti/{id}`
Ovlast: autor ili administrator. Greške: `401`, `403 ZABRANJENO` (tuđa obavijest za radnika), `404`.

### `POST /obavijesti`
Ovlast: radnik, administrator (CSRF). Autor je prijavljeni korisnik; `autor_id` iz zahtjeva se zanemaruje.

Zahtjev:
```json
{
  "naslov": "Zatvaranje razine B",
  "sazetak": "Razina B zatvorena je 12. prosinca.",
  "sadrzaj": "<p>Zbog čišćenja je razina B <strong>zatvorena</strong>.</p>",
  "kategorija_id": 2,
  "parkiraliste_id": 1,
  "status": "nacrt"
}
```
Pravila: `naslov` 3–180 znakova; `sazetak` 1–500 znakova; `sadrzaj` je obavezan (do 100 000 znakova i ne smije biti prazan nakon sanitizacije); `kategorija_id` mora postojati; `parkiraliste_id` je `null` ili postojeće parkiralište; `status` je `nacrt` (zadano) ili `objavljena`.

Odgovor `201`: `{ "data": { ...CMS obavijest } }`. Greške: `400`, `401`, `403`.

### `PATCH /obavijesti/{id}`
Ovlast: autor (radnik) ili administrator (CSRF). Šalju se samo polja koja se mijenjaju. Promjena `status` služi za objavu i povlačenje:
- `"status": "objavljena"` objavljuje obavijest (`objavljeno` = trenutak objave);
- `"status": "povucena"` povlači obavijest iz javnog prikaza;
- `"status": "nacrt"` vraća obavijest u nacrt.

Vrijeme zadnje izmjene (`azurirano`) baza bilježi sama. Odgovor `200`. Greške: `400`, `401`, `403 ZABRANJENO` (radnik i tuđa obavijest), `404`.

### `DELETE /obavijesti/{id}`
Ovlast: autor (radnik) ili administrator (CSRF). Briše obavijest i datoteku slike. Potvrdu brisanja traži frontend.

Odgovor `204`. Greške: `401`, `403`, `404`.

### `POST /obavijesti/{id}/slika`
Ovlast: autor (radnik) ili administrator (CSRF). **Upload ili zamjena** slike (jedna slika po obavijesti). Kod zamjene se stara datoteka briše.

Zahtjev je `multipart/form-data` s poljem `slika`, uz zaglavlje `X-CSRF-Token`:
```ts
const fd = new FormData()
fd.append('slika', datoteka)
await fetch(`/api/v1/obavijesti/${id}/slika`, { method: 'POST', headers: { 'X-CSRF-Token': token }, body: fd })
```
Pravila: najviše **2 MB**; stvarni sadržaj (ne ekstenzija ni zaglavlje preglednika) mora biti JPEG, PNG ili WebP; najviše 4000 × 4000 px. Datoteka se sprema pod nasumičnim imenom izvan javne mape.

Odgovor `200`: `{ "data": { ...CMS obavijest sa slika_url } }`. Greške: `400` (datoteka nije poslana), `401`, `403`, `404`, `413 PREVELIKA_DATOTEKA`, `415 NEPODRZANI_TIP`.

### `DELETE /obavijesti/{id}/slika`
Ovlast: autor (radnik) ili administrator (CSRF). Odgovor `204`. Greške: `401`, `403`, `404` (obavijest ne postoji ili nema sliku).

---

## 11. Kategorije

Objekt **kategorija**: `{ "id": 1, "naziv": "Radovi", "broj_objavljenih": 3 }`. Administrator dodatno dobiva `broj_obavijesti`, ukupan broj obavijesti uključujući nacrte i povučene.

### `GET /kategorije`
Ovlast: svi. Vraća sve kategorije abecednim redom, bez straničenja: `{ "data": [ ...kategorija ] }`.

### `POST /kategorije`
Ovlast: administrator (CSRF). Zahtjev: `{ "naziv": "Događanja" }` (2–80 znakova, jedinstveno).

Odgovor `201`. Greške: `400`, `401`, `403`, `409 SUKOB` (naziv već postoji).

### `PATCH /kategorije/{id}`
Ovlast: administrator (CSRF). Zahtjev: `{ "naziv": "Novi naziv" }`. Odgovor `200`. Greške: `400`, `401`, `403`, `404`, `409`.

### `DELETE /kategorije/{id}`
Ovlast: administrator (CSRF). **Kategorija koja ima ijednu obavijest (u bilo kojem statusu) ne može se obrisati.** Odgovor `204`.

Greške: `401`, `403`, `404`, `409 KATEGORIJA_U_UPORABI`:
```json
{ "greska": { "kod": "KATEGORIJA_U_UPORABI", "poruka": "Kategorija sadrži 4 obavijesti i ne može se obrisati. Najprije premjestite ili obrišite obavijesti." } }
```
Kategorija „Ostalo“ u testnim podacima je prazna, pa se njezino brisanje može demonstrirati.

---

## 12. Administracija korisnika

Ovlast za sve rute u ovom odjeljku: **administrator**.

### `GET /korisnici`
Parametri: `pretraga` (ime, prezime, e-mail), `uloga` (`korisnik` \| `radnik` \| `administrator`), `aktivan` (`1` \| `0`), `stranica`, `po_stranici`.

Odgovor `200`: popis objekata korisnik sa straničenjem.

### `GET /korisnici/{id}`
Odgovor `200`: korisnik, s brojem rezervacija i parkiranja (`broj_rezervacija`, `broj_parkiranja`). Greške: `404`.

### `PATCH /korisnici/{id}`
CSRF. Mijenja ulogu i/ili aktivnost.

Zahtjev: `{ "uloga": "radnik" }` ili `{ "aktivan": false }`

Pravila: administrator ne može deaktivirati sam sebe ni sebi oduzeti ulogu administratora (`403`). Deaktivacija vrijedi **odmah i za otvorene sesije**. Svaka promjena se zapisuje u dnevnik.

Odgovor `200`: `{ "data": { ...korisnik } }`. Greške: `400` (nepoznata uloga), `401`, `403`, `404`.

### `GET /uloge`
Odgovor `200`: `{ "data": [ { "id": 1, "naziv": "korisnik" }, { "id": 2, "naziv": "radnik" }, { "id": 3, "naziv": "administrator" } ] }`

---

## 13. Statistika

Ovlast za sve rute u ovom odjeljku: **administrator**. Sve primaju `od` i `do` (datumi). Bez njih se gleda zadnjih 30 dana.

### `GET /statistika/zauzetost`
Najzauzetija parkirališta, od najzauzetijeg.
```json
{
  "data": [
    {
      "parkiraliste": { "id": 1, "naziv": "Demo parkiralište Centar" },
      "broj_parkiranja": 5,
      "ukupno_sati": 15.9,
      "prosjecno_trajanje_min": 191,
      "broj_rezervacija": 3,
      "iskoristenost_posto": 2.8
    }
  ],
  "meta": { "od": "2026-11-08", "do": "2026-12-08" }
}
```
`iskoristenost_posto` je omjer zbroja sati parkiranja i ukupnog kapaciteta (broj mjesta × sati otvorenosti u razdoblju).

### `GET /statistika/prihodi`
Parametri: `grupiranje` (`dan` (zadano) \| `mjesec`), `parkiraliste_id`.
```json
{
  "data": {
    "ukupno": 72.5,
    "razdoblja": [ { "razdoblje": "2026-12-02", "broj_parkiranja": 1, "iznos": 4.0 } ],
    "po_parkiralistima": [ { "parkiraliste": { "id": 1, "naziv": "Demo parkiralište Centar" }, "iznos": 40.0 } ]
  },
  "meta": { "od": "2026-11-08", "do": "2026-12-08", "grupiranje": "dan" }
}
```

### `GET /statistika/potraznja`
Razdoblja najveće potražnje, prema ulascima vozila i početcima rezervacija.
```json
{
  "data": {
    "po_satima": [ { "sat": 8, "ulasci": 4, "rezervacije": 1 } ],
    "po_danima": [ { "dan": 1, "naziv": "ponedjeljak", "ulasci": 2, "rezervacije": 1 } ],
    "najveca_potraznja": { "sat": 8, "dan": "ponedjeljak" }
  },
  "meta": { "od": "2026-11-08", "do": "2026-12-08" }
}
```
`po_satima` uvijek ima 24 elementa (0–23), a `po_danima` 7 elemenata (1 = ponedjeljak). Ako u razdoblju nema ulazaka ni rezervacija, `najveca_potraznja` je `null`.

---

## 14. Dnevnik aktivnosti

### `GET /dnevnik`
Ovlast: administrator. Popis važnih administratorskih radnji, od najnovije.

Parametri: `radnja`, `entitet`, `korisnik_id`, `od`, `do`, `stranica`, `po_stranici`.
```json
{
  "data": [
    { "id": 12, "korisnik": { "id": 1, "ime": "Ana", "prezime": "Admin" }, "radnja": "deaktivacija", "entitet": "korisnik", "entitet_id": 5, "stvoreno": "2026-12-08T10:20:00+01:00" }
  ],
  "meta": { "stranica": 1, "po_stranici": 10, "ukupno": 1, "ukupno_stranica": 1 }
}
```
Radnje koje se bilježe:

| Entitet | Radnje |
|---|---|
| `korisnik` | `promjena_uloge`, `aktivacija`, `deaktivacija` |
| `parkiraliste` | `stvaranje`, `izmjena`, `deaktivacija`, `geokodiranje` |
| `mjesto` | `stvaranje`, `izmjena` |
| `cjenik` | `stvaranje` |
| `kategorija` | `stvaranje`, `izmjena`, `brisanje` |
| `obavijest` | `stvaranje`, `izmjena`, `objava`, `povlacenje`, `brisanje`, `slika_postavljena`, `slika_uklonjena` |
| `rezervacija` | `otkazivanje` (samo kad otkazuje administrator) |

---

## 15. Pregled svih ruta

Sve putanje su relativne na `/api/v1`. „CSRF“ znači da je potrebno zaglavlje `X-CSRF-Token`.

| Metoda | Putanja | Ovlast |
|---|---|---|
| GET | `/auth/csrf` | svi |
| POST | `/auth/registracija` | svi, CSRF |
| POST | `/auth/prijava` | svi, CSRF |
| POST | `/auth/odjava` | prijavljeni, CSRF |
| GET | `/auth/ja` | prijavljeni |
| PATCH | `/profil` | prijavljeni, CSRF |
| PUT | `/profil/lozinka` | prijavljeni, CSRF |
| GET | `/parkiralista` | svi |
| GET | `/parkiralista/gradovi` | svi |
| GET | `/parkiralista/{id}` | svi |
| GET | `/parkiralista/{id}/mjesta` | svi |
| GET | `/parkiralista/{id}/dostupnost` | svi |
| GET | `/parkiralista/{id}/cjenici` | svi |
| GET | `/parkiralista/{id}/vrijeme` | svi |
| POST | `/parkiralista` | administrator, CSRF |
| PATCH | `/parkiralista/{id}` | administrator, CSRF |
| DELETE | `/parkiralista/{id}` | administrator, CSRF |
| POST | `/parkiralista/{id}/geokodiraj` | administrator, CSRF |
| POST | `/parkiralista/{id}/mjesta` | administrator, CSRF |
| PATCH | `/mjesta/{id}` | administrator, CSRF |
| POST | `/parkiralista/{id}/cjenici` | administrator, CSRF |
| GET | `/rezervacije` | prijavljeni (korisnik vidi svoje) |
| GET | `/rezervacije/{id}` | vlasnik, radnik, administrator |
| POST | `/rezervacije` | prijavljeni, CSRF |
| POST | `/rezervacije/{id}/otkazivanje` | vlasnik, administrator, CSRF |
| GET | `/parkiranja` | prijavljeni (korisnik vidi svoje) |
| GET | `/parkiranja/troskovi` | prijavljeni |
| POST | `/parkiranja` | radnik, administrator, CSRF |
| POST | `/parkiranja/{id}/izlaz` | radnik, administrator, CSRF |
| GET | `/obavijesti` | svi (samo objavljene) |
| GET | `/obavijesti/{id}` | svi (samo objavljene) |
| GET | `/slike/{datoteka}` | svi (samo slike objavljenih) |
| GET | `/cms/obavijesti` | radnik (vlastite), administrator |
| GET | `/cms/obavijesti/{id}` | autor, administrator |
| POST | `/obavijesti` | radnik, administrator, CSRF |
| PATCH | `/obavijesti/{id}` | autor, administrator, CSRF |
| DELETE | `/obavijesti/{id}` | autor, administrator, CSRF |
| POST | `/obavijesti/{id}/slika` | autor, administrator, CSRF |
| DELETE | `/obavijesti/{id}/slika` | autor, administrator, CSRF |
| GET | `/kategorije` | svi |
| POST | `/kategorije` | administrator, CSRF |
| PATCH | `/kategorije/{id}` | administrator, CSRF |
| DELETE | `/kategorije/{id}` | administrator, CSRF |
| GET | `/korisnici` | administrator |
| GET | `/korisnici/{id}` | administrator |
| PATCH | `/korisnici/{id}` | administrator, CSRF |
| GET | `/uloge` | administrator |
| GET | `/statistika/zauzetost` | administrator |
| GET | `/statistika/prihodi` | administrator |
| GET | `/statistika/potraznja` | administrator |
| GET | `/dnevnik` | administrator |

Ukupno: **51 krajnja točka**.
