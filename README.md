# SmartPark

Web-aplikacija za pametno upravljanje parkirališnim mjestima. Posjetitelji na karti pregledavaju parkirališta, cijene, radno vrijeme i slobodna mjesta. Registrirani korisnici rezerviraju mjesto i prate povijest parkiranja i troškove. Radnici evidentiraju ulaz i izlaz vozila, a sustav sam obračunava cijenu. Administratori upravljaju parkiralištima, cjenicima, obavijestima, kategorijama i korisnicima.

## Tehnologije
- **Backend:** čisti PHP 8.2 (bez frameworka), REST API u JSON formatu, PDO
- **Baza:** MariaDB 10.4 / MySQL 8 (XAMPP)
- **Frontend:** React, TypeScript, Vite, Leaflet
- **Vanjski servisi:** Nominatim (geokodiranje), Open-Meteo (vremenska prognoza), OpenStreetMap (karta)

## Struktura
```
backend/
  public/index.php        jedina javna PHP datoteka (front controller)
  routes.php              popis svih ruta API-ja
  src/Core/               router, zahtjev/odgovor, baza, sesija, CSRF, prijava, validacija
  src/Controllers/        kontroleri (čitaju zahtjev, provjeravaju ovlasti, vraćaju odgovor)
  src/Services/           poslovna logika (rezervacije, obračun, obavijesti, upload…)
  src/Repositories/       SQL upiti (samo pripremljeni upiti s vezanim parametrima)
  src/External/           klijenti za Nominatim i Open-Meteo
  src/Prikaz/             pretvaranje redaka iz baze u JSON
  schemas/                JSON Schema za unos podataka
  database/               schema.sql, seed.sql, migrations/
  storage/                uploadi, cache i logovi (izvan javne mape, nije na GitHubu)
  tests/                  PHPUnit testovi i HTTP scenariji
docs/
  api.md                  dokumentacija API-ja (sve rute, primjeri, greške)
  vanjski-servisi.md      opis integracije Nominatima i Open-Meteo
  testiranje.md           testni scenariji s očekivanim i dobivenim rezultatom
  er-dijagram.png
frontend/                 React aplikacija
```

## Zahtjevi
- **PHP 8.2** s ekstenzijama `pdo_mysql`, `curl`, `fileinfo`, `mbstring`, `json`, `openssl` i `zip` (zip treba Composeru). U XAMPP-u su sve osim `zip` uključene; za `zip` u `C:\xampp\php\php.ini` ukloniti `;` ispred `extension=zip`.
- **Composer 2**
- **MariaDB 10.4+ ili MySQL 8** (XAMPP)
- **Node.js 20+** (za frontend)

Ako je u PATH-u neki drugi PHP, provjeriti da `php -v` pokazuje XAMPP-ov PHP 8.2 (`C:\xampp\php` treba biti prvi u PATH-u).

## Postavljanje (Windows, XAMPP)

1. Klonirati repozitorij:
   ```
   git clone https://github.com/MrFr4nn/smartpark.git
   cd smartpark
   ```
2. U XAMPP-u pokrenuti MySQL i kao `root` stvoriti bazu i korisnika (umjesto `TVOJA_LOZINKA` upisati svoju):
   ```sql
   CREATE DATABASE smartpark CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'smartpark'@'localhost' IDENTIFIED BY 'TVOJA_LOZINKA';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES ON smartpark.* TO 'smartpark'@'localhost';
   ```
3. Iz mape `smartpark` izvršiti, svaku naredbu **samo jednom** i ovim redom:
   ```
   mysql -u smartpark -p --default-character-set=utf8mb4 smartpark -e "source backend/database/schema.sql"
   mysql -u smartpark -p --default-character-set=utf8mb4 smartpark -e "source backend/database/seed.sql"
   mysql -u smartpark -p --default-character-set=utf8mb4 smartpark -e "source backend/database/migrations/001_geokodiranje.sql"
   ```
   Ako su `schema.sql` i `seed.sql` već pokrenuti, pokrenuti samo migraciju.
4. Kopirati `backend/config/config.example.php` u `backend/config/config.local.php` i upisati lozinku baze. Ostale postavke imaju zadane vrijednosti; mogu se po potrebi nadjačati u istoj datoteci (npr. `'app' => ['demo' => true]` za demonstraciju kvara vanjskog servisa). `config.local.php` se ne commita.
5. Instalirati PHP biblioteke:
   ```
   cd backend
   composer install
   ```

## Pokretanje

**Backend** (iz mape `backend`):
```
composer serve
```
API je tada na `http://localhost:8000/api/v1`, npr. <http://localhost:8000/api/v1/parkiralista>.

Može se koristiti i Apache iz XAMPP-a: `DocumentRoot` (ili alias) usmjeriti na `backend/public`. `public/.htaccess` sve zahtjeve šalje na `index.php`, a `backend/.htaccess` i `storage/.htaccess` zabranjuju pristup ostatku koda i uploadima.

**Frontend** (iz mape `frontend`):
```
npm install
npm run dev
```
Vite proxy prosljeđuje `/api` na `http://localhost:8000` (vidi `docs/api.md`, odjeljak 1).

## Testovi
Iz mape `backend`:
```
composer test              # PHPUnit: obračun, radno vrijeme, validacija, sanitizacija HTML-a, JSON Schema, vanjski servisi
composer validate-schema   # provjera valjanog i nevaljanog primjera rezervacije prema JSON Schemi
```
HTTP scenariji (uz pokrenut backend; lozinka testnih računa nije u repozitoriju):
```
$env:SMARTPARK_TEST_LOZINKA = '...'   # PowerShell
php tests/scenariji.php
```
Rezultati su opisani u `docs/testiranje.md`.

## Korisničke uloge
| Uloga | Ovlasti |
|---|---|
| posjetitelj | pregled parkirališta, karte, cjenika, dostupnosti, prognoze i objavljenih obavijesti; registracija i prijava |
| korisnik | uz to vlastiti profil i lozinka, rezervacije, povijest parkiranja i troškova |
| radnik | uz to pregled svih rezervacija i parkiranja, evidencija ulaza i izlaza, vlastite obavijesti (CMS) |
| administrator | sve: parkirališta, mjesta, cjenici, sve rezervacije i obavijesti, kategorije, korisnici i uloge, statistika, dnevnik aktivnosti |

Registracijom se uvijek dobiva uloga `korisnik`. Testni računi (`admin@`, `radnik1@`, `radnik2@`, `korisnik1@`, `korisnik2@`, `neaktivni@example.test`) nalaze se u `seed.sql`, a njihova lozinka predaje se kroz LMS.

## Sigurnost (sažetak)
- lozinke: `password_hash()` / `password_verify()`; prijava ograničena na 5 neuspjelih pokušaja u 15 minuta po e-mailu;
- svi SQL upiti su pripremljeni, s vezanim parametrima (emulacija je isključena);
- sesija u kolačiću `HttpOnly` i `SameSite=Lax` (`Secure` na HTTPS-u), novi ID sesije nakon prijave i promjene lozinke, sigurna odjava;
- CSRF token (zaglavlje `X-CSRF-Token`) za svaki zahtjev koji mijenja podatke;
- ovlasti i vlasništvo nad zapisom provjeravaju se na poslužitelju za svaku zaštićenu rutu; deaktivacija računa vrijedi odmah, i za otvorene sesije;
- HTML iz uređivača čisti se HTMLPurifierom (bijela lista oznaka); API vraća JSON s `X-Content-Type-Options: nosniff` i restriktivnim CSP-om;
- upload: najviše 2 MB, vrsta se provjerava iz sadržaja (JPEG, PNG, WebP), nasumično ime, spremanje izvan javne mape bez mogućnosti izvršavanja;
- greške se korisniku prikazuju bez SQL-a, putanja i tajni; detalji idu samo u `backend/storage/logs`;
- tajne su samo u `config.local.php` (u `.gitignore`).

## Biblioteke
| Biblioteka | Namjena |
|---|---|
| [ezyang/htmlpurifier](https://github.com/ezyang/htmlpurifier) | sanitizacija HTML-a iz uređivača obogaćenog teksta |
| [opis/json-schema](https://github.com/opis/json-schema) | provjera unosa prema JSON Schemi |
| [phpunit/phpunit](https://phpunit.de) (samo za razvoj) | automatizirani testovi |

Točne verzije su u `backend/composer.lock`. Biblioteke frontenda su u `frontend/package.json`.

## Dokumentacija
- [docs/api.md](docs/api.md) – REST API: metode, putanje, ovlasti, parametri, primjeri i greške
- [docs/vanjski-servisi.md](docs/vanjski-servisi.md) – Nominatim i Open-Meteo
- [docs/testiranje.md](docs/testiranje.md) – testni scenariji
- [docs/er-dijagram.png](docs/er-dijagram.png) – ER dijagram baze

## Korištenje AI alata
Claude je korišten kao pomoć pri planiranju i izradi sheme baze, testnih podataka i dijelova koda za dizajn. Pri izradi backenda (Claude Code) korišten je za planiranje strukture API-ja, pisanje i pregled PHP koda, dokumentacije i testova. Sav generirani kod pregledan je, provjeren testovima i prilagođen projektu. U AI alate nisu unošene stvarne lozinke ni osobni podaci.
