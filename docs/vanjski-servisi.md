# Vanjski servis: Open-Meteo

SmartPark koristi Open-Meteo za vremensku prognozu na lokaciji parkirališta (`backend/src/External/OpenMeteoKlijent.php`, `backend/src/Services/PrognozaServis.php`). Servis ne traži API ključ, pa u repozitoriju i u frontendu nema tajnih ključeva. Poziva ga samo backend, a frontend dobiva već obrađene podatke preko vlastitog API-ja.

Karta na frontendu (Leaflet) koristi OpenStreetMap pločice uz obaveznu atribuciju „© OpenStreetMap contributors“.

HTTP klijent (`backend/src/External/HttpKlijent.php`) radi preko cURL-a:
- vremensko ograničenje: 3 s za spajanje i 5 s za cijeli zahtjev (`config.example.php` → `vanjski.open_meteo.timeout`);
- samo HTTPS uz provjeru certifikata; preusmjeravanja se ne slijede;
- svaki status osim 200, prekid veze, timeout i odgovor koji nije valjan JSON pretvaraju se u `VanjskiServisIznimka`. Korisnik dobiva razumljivu poruku, nikad tehničke detalje.

## Open-Meteo – vremenska prognoza

**Kada se poziva:** `GET /api/v1/parkiralista/{id}/vrijeme`, ali samo kad u bazi nema svježe prognoze.

**Zahtjev:**
`GET https://api.open-meteo.com/v1/forecast?latitude=45.8131&longitude=15.9747&current=temperature_2m,precipitation,weather_code,wind_speed_10m&hourly=temperature_2m,precipitation_probability,weather_code&timezone=Europe/Zagreb&forecast_days=2`

**Izdvojeni podaci:** trenutna temperatura, oborine, vjetar i WMO šifra vremena (opis na hrvatskom), te sljedećih 12 sati (temperatura, vjerojatnost oborina, šifra vremena).

**Provjera strukture:** moraju postojati `current` i `hourly`; `current.temperature_2m`, `precipitation` i `wind_speed_10m` moraju biti brojevi, a `weather_code` cijeli broj; nizovi u `hourly` moraju postojati i imati istu duljinu. Odgovor koji to ne zadovoljava tretira se kao greška servisa.

**Spremanje i izbjegavanje ponovnih poziva:** valjan odgovor sprema se u tablicu `vremenske_prognoze` (`podaci`, `dohvaceno`). Unutar 30 minuta (`vanjski.open_meteo.cache_minuta`) vraća se spremljena prognoza bez poziva servisa.

**Obrada grešaka:**

| Situacija | Ponašanje |
|---|---|
| svježa prognoza u bazi | vraća se iz baze, `zastarjelo: false` |
| servis vrati valjane podatke | spremaju se, `dohvaceno` je trenutak dohvata, `zastarjelo: false` |
| servis ne odgovori ili vrati grešku, a u bazi postoje stariji podaci | `200` sa spremljenim podacima, `zastarjelo: true` i `dohvaceno` = vrijeme zadnjeg uspješnog dohvata (frontend ga prikazuje korisniku) |
| odgovor nema očekivanu strukturu | isto kao kvar servisa |
| nema ni servisa ni spremljenih podataka | `503 SERVIS_NEDOSTUPAN`: „Vremenska prognoza trenutno nije dostupna. Pokušajte kasnije.“ |
| parkiralište nema koordinate | `404` s porukom da prognoza nije dostupna |

**Uvjeti korištenja:** besplatna razina Open-Meteo namijenjena je nekomercijalnoj uporabi (do 10 000 poziva dnevno) uz navođenje izvora. API vraća `"izvor": "Open-Meteo.com"`, a frontend ga prikazuje uz prognozu.

## Demonstracija kvara

Kad je u `config.local.php` postavljeno `'app' => ['demo' => true]`, administrator može simulirati kvar bez isključivanja mreže:

- `GET /api/v1/parkiralista/1/vrijeme?simuliraj=nedostupan` – servis „ne odgovara“;
- `GET /api/v1/parkiralista/1/vrijeme?simuliraj=neispravno` – servis vraća odgovor bez potrebnih polja.

Ako je prognoza prije toga barem jednom uspješno dohvaćena, odgovor je `200` sa `zastarjelo: true`; inače `503`. Bez demo načina ili za korisnika koji nije administrator parametar se odbija (`403`), pa se simulacija ne može zloupotrijebiti na javnoj instalaciji.

Obrada neispravnih odgovora pokrivena je i automatskim testovima (`backend/tests/Unit/VanjskiServisiTest.php`).
