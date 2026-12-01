SET NAMES utf8mb4;

CREATE TABLE uloge (
    id    TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    naziv VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE korisnici (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uloga_id     TINYINT UNSIGNED NOT NULL,
    ime          VARCHAR(60)  NOT NULL,
    prezime      VARCHAR(60)  NOT NULL,
    email        VARCHAR(190) NOT NULL UNIQUE,
    lozinka_hash VARCHAR(255) NOT NULL,
    aktivan      BOOLEAN  NOT NULL DEFAULT TRUE,
    stvoreno     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    azurirano    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_korisnici_uloga FOREIGN KEY (uloga_id) REFERENCES uloge(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE parkiralista (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    naziv             VARCHAR(100) NOT NULL,
    adresa            VARCHAR(190) NOT NULL,
    grad              VARCHAR(80)  NOT NULL,
    geografska_sirina DECIMAL(10,7) NULL,
    geografska_duzina DECIMAL(10,7) NULL,
    radi_od           TIME NOT NULL DEFAULT '00:00:00',
    radi_do           TIME NOT NULL DEFAULT '24:00:00',
    aktivno           BOOLEAN  NOT NULL DEFAULT TRUE,
    stvoreno          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    azurirano         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_parkiralista_radno_vrijeme CHECK (radi_do > radi_od)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE parkirna_mjesta (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parkiraliste_id INT UNSIGNED NOT NULL,
    oznaka          VARCHAR(20) NOT NULL,
    tip             ENUM('standardno','invalidsko','elektricno') NOT NULL DEFAULT 'standardno',
    aktivno         BOOLEAN NOT NULL DEFAULT TRUE,
    CONSTRAINT uq_mjesto UNIQUE (parkiraliste_id, oznaka),
    CONSTRAINT fk_mjesta_parkiraliste FOREIGN KEY (parkiraliste_id) REFERENCES parkiralista(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cjenici (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parkiraliste_id INT UNSIGNED NOT NULL,
    cijena_po_satu  DECIMAL(8,2) NOT NULL,
    dnevni_maksimum DECIMAL(8,2) NULL,
    vrijedi_od      DATETIME NOT NULL,
    vrijedi_do      DATETIME NULL,
    CONSTRAINT chk_cjenik_cijena CHECK (cijena_po_satu >= 0),
    CONSTRAINT chk_cjenik_maksimum CHECK (dnevni_maksimum IS NULL OR dnevni_maksimum >= 0),
    CONSTRAINT chk_cjenik_razdoblje CHECK (vrijedi_do IS NULL OR vrijedi_do > vrijedi_od),
    CONSTRAINT fk_cjenici_parkiraliste FOREIGN KEY (parkiraliste_id) REFERENCES parkiralista(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rezervacije (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    korisnik_id INT UNSIGNED NOT NULL,
    mjesto_id   INT UNSIGNED NOT NULL,
    pocetak     DATETIME NOT NULL,
    kraj        DATETIME NOT NULL,
    status      ENUM('aktivna','otkazana','iskoristena','istekla') NOT NULL DEFAULT 'aktivna',
    stvoreno    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    azurirano   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_rezervacija_termin CHECK (kraj > pocetak),
    CONSTRAINT fk_rezervacije_korisnik FOREIGN KEY (korisnik_id) REFERENCES korisnici(id),
    CONSTRAINT fk_rezervacije_mjesto FOREIGN KEY (mjesto_id) REFERENCES parkirna_mjesta(id),
    INDEX idx_rezervacije_termin (mjesto_id, status, pocetak, kraj)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE parkiranja (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    rezervacija_id  INT UNSIGNED NULL UNIQUE,
    korisnik_id     INT UNSIGNED NULL,          
    mjesto_id       INT UNSIGNED NOT NULL,
    registracija    VARCHAR(15) NOT NULL,
    ulaz            DATETIME NOT NULL,
    izlaz           DATETIME NULL,
    cijena_po_satu  DECIMAL(8,2) NOT NULL,     
    dnevni_maksimum DECIMAL(8,2) NULL,
    iznos           DECIMAL(10,2) NULL,
    evidentirao_id  INT UNSIGNED NULL,
    zauzeto_mjesto_id INT UNSIGNED AS (IF(izlaz IS NULL, mjesto_id, NULL)) PERSISTENT,
    CONSTRAINT uq_zauzeto_mjesto UNIQUE (zauzeto_mjesto_id),
    CONSTRAINT chk_parkiranje_vrijeme CHECK (izlaz IS NULL OR izlaz >= ulaz),
    CONSTRAINT chk_parkiranje_iznos CHECK (iznos IS NULL OR iznos >= 0),
    CONSTRAINT fk_parkiranja_rezervacija FOREIGN KEY (rezervacija_id) REFERENCES rezervacije(id),
    CONSTRAINT fk_parkiranja_korisnik FOREIGN KEY (korisnik_id) REFERENCES korisnici(id),
    CONSTRAINT fk_parkiranja_mjesto FOREIGN KEY (mjesto_id) REFERENCES parkirna_mjesta(id),
    CONSTRAINT fk_parkiranja_evidentirao FOREIGN KEY (evidentirao_id) REFERENCES korisnici(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kategorije (
    id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    naziv VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE obavijesti (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kategorija_id   INT UNSIGNED NOT NULL,
    autor_id        INT UNSIGNED NOT NULL,
    parkiraliste_id INT UNSIGNED NULL,           
    naslov          VARCHAR(180) NOT NULL,
    sazetak         VARCHAR(500) NOT NULL,
    sadrzaj         MEDIUMTEXT NOT NULL,
    status          ENUM('nacrt','objavljena','povucena') NOT NULL DEFAULT 'nacrt',
    objavljeno      DATETIME NULL,
    stvoreno        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    azurirano       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_obavijesti_kategorija FOREIGN KEY (kategorija_id) REFERENCES kategorije(id) ON DELETE RESTRICT,
    CONSTRAINT fk_obavijesti_autor FOREIGN KEY (autor_id) REFERENCES korisnici(id),
    CONSTRAINT fk_obavijesti_parkiraliste FOREIGN KEY (parkiraliste_id) REFERENCES parkiralista(id) ON DELETE SET NULL,
    INDEX idx_obavijesti_javne (status, objavljeno)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE slike (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    obavijest_id   INT UNSIGNED NOT NULL UNIQUE,
    naziv_datoteke VARCHAR(100) NOT NULL UNIQUE,
    izvorni_naziv  VARCHAR(190) NOT NULL,
    mime_tip       VARCHAR(50)  NOT NULL,
    velicina       INT UNSIGNED NOT NULL,    
    stvoreno       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_slike_obavijest FOREIGN KEY (obavijest_id) REFERENCES obavijesti(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vremenske_prognoze (
    parkiraliste_id INT UNSIGNED PRIMARY KEY,
    podaci          LONGTEXT NOT NULL,          
    dohvaceno       DATETIME NOT NULL,          
    CONSTRAINT chk_prognoza_json CHECK (JSON_VALID(podaci)),
    CONSTRAINT fk_prognoze_parkiraliste FOREIGN KEY (parkiraliste_id) REFERENCES parkiralista(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dnevnik_aktivnosti (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    korisnik_id INT UNSIGNED NOT NULL,
    radnja      VARCHAR(50) NOT NULL,
    entitet     VARCHAR(50) NOT NULL,
    entitet_id  INT UNSIGNED NULL,
    stvoreno    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_dnevnik_korisnik FOREIGN KEY (korisnik_id) REFERENCES korisnici(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
