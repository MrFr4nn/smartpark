-- Migracija 001: podaci o geokodiranju adrese parkirališta (Nominatim).
-- Pokreće se jednom, nakon schema.sql i seed.sql:
--   mysql -u smartpark -p --default-character-set=utf8mb4 smartpark -e "source backend/database/migrations/001_geokodiranje.sql"
--
-- geokodirano  - vrijeme zadnjeg uspješnog dohvata koordinata s Nominatima
--                (NULL ako su koordinate unesene ručno ili iz testnih podataka)
-- geokod_adresa - adresa koju je Nominatim pronašao (display_name), radi provjere

SET NAMES utf8mb4;

ALTER TABLE parkiralista
    ADD COLUMN geokodirano   DATETIME     NULL AFTER geografska_duzina,
    ADD COLUMN geokod_adresa VARCHAR(255) NULL AFTER geokodirano;
