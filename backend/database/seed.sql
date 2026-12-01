-- SmartPark: izmisljeni testni podaci za demonstraciju.
-- Pokrece se jednom, nakon schema.sql, nad praznim tablicama.
-- Datumi se racunaju od dana pokretanja. Lozinka testnih racuna nije zapisana u repozitoriju.

SET NAMES utf8mb4;
START TRANSACTION;

INSERT INTO uloge (id, naziv) VALUES (1,'korisnik'), (2,'radnik'), (3,'administrator');

INSERT INTO korisnici (id, uloga_id, ime, prezime, email, lozinka_hash, aktivan) VALUES
(1,3,'Ana','Admin','admin@example.test','$2y$10$pz3j8540G2EfmmCpStcHJ.kkYhXPXo5cYNJm8hERiyfCwvI0QusLW',1),
(2,2,'Rino','Radnik','radnik1@example.test','$2y$10$lilk95aElPMbvPeF5AXeS.924B2Uv047tCE0vsTa6yPYVQ9EdTzzq',1),
(3,2,'Rea','Radnica','radnik2@example.test','$2y$10$PNBwquuVYBwT4damWNUxzeQPOSJXonggbeRGOP8m6Z49WOw6mye.W',1),
(4,1,'Karlo','Korisnik','korisnik1@example.test','$2y$10$O2fYu77RXTrL0kIy6hFoA.URIsVfdq.mKfPD3HA5Xb01uGoVWfuT2',1),
(5,1,'Klara','Korisnica','korisnik2@example.test','$2y$10$IXItKcQ6LbMsHJPREcSlA.H1Egv4pBwmDbt4MOB97EidEgmkZ7yx.',1),
(6,1,'Niko','Neaktivni','neaktivni@example.test','$2y$10$wFvx2YgfPqWXusDW6yxaSeJZVOvTeVUIP36oLW20uI0XefQ5T1jO.',0);

INSERT INTO parkiralista (id, naziv, adresa, grad, geografska_sirina, geografska_duzina, radi_od, radi_do) VALUES
(1,'Demo parkiralište Centar','Ilica 1','Zagreb',45.8131000,15.9747000,'00:00:00','24:00:00'),
(2,'Demo parkiralište Kolodvor','Trg kralja Tomislava 12','Zagreb',45.8049000,15.9786000,'06:00:00','22:00:00'),
(3,'Demo parkiralište Sisak','Rimska ulica 10','Sisak',45.4850000,16.3730000,'07:00:00','21:00:00');

INSERT INTO parkirna_mjesta (id, parkiraliste_id, oznaka, tip) VALUES
(1,1,'A1','standardno'),
(2,1,'A2','standardno'),
(3,1,'A3','standardno'),
(4,1,'A4','standardno'),
(5,1,'A5','standardno'),
(6,1,'A6','standardno'),
(7,1,'A7','elektricno'),
(8,1,'A8','invalidsko'),
(9,2,'B1','standardno'),
(10,2,'B2','standardno'),
(11,2,'B3','standardno'),
(12,2,'B4','standardno'),
(13,2,'B5','elektricno'),
(14,2,'B6','invalidsko'),
(15,3,'C1','standardno'),
(16,3,'C2','standardno'),
(17,3,'C3','standardno'),
(18,3,'C4','elektricno'),
(19,3,'C5','invalidsko');

INSERT INTO cjenici (parkiraliste_id, cijena_po_satu, dnevni_maksimum, vrijedi_od, vrijedi_do) VALUES
(1,1.60,12.00,'2025-01-01 00:00:00','2026-01-01 00:00:00'),
(1,2.00,14.00,'2026-01-01 00:00:00',NULL),
(2,1.50,10.00,'2026-01-01 00:00:00',NULL),
(3,1.00,6.00,'2026-01-01 00:00:00',NULL);

INSERT INTO rezervacije (id, korisnik_id, mjesto_id, pocetak, kraj, status) VALUES
(1,4,1,TIMESTAMP(CURDATE() - INTERVAL 6 DAY,'08:00:00'),TIMESTAMP(CURDATE() - INTERVAL 6 DAY,'10:00:00'),'iskoristena'),
(2,5,9,TIMESTAMP(CURDATE() - INTERVAL 2 DAY,'10:00:00'),TIMESTAMP(CURDATE() - INTERVAL 2 DAY,'12:00:00'),'istekla'),
(3,4,2,TIMESTAMP(CURDATE() + INTERVAL 1 DAY,'12:00:00'),TIMESTAMP(CURDATE() + INTERVAL 1 DAY,'14:00:00'),'otkazana'),
(4,4,3,TIMESTAMP(CURDATE() + INTERVAL 1 DAY,'09:00:00'),TIMESTAMP(CURDATE() + INTERVAL 1 DAY,'11:00:00'),'aktivna'),
(5,5,10,TIMESTAMP(CURDATE() + INTERVAL 2 DAY,'15:00:00'),TIMESTAMP(CURDATE() + INTERVAL 2 DAY,'18:00:00'),'aktivna');

-- zavrsena parkiranja
INSERT INTO parkiranja (id, rezervacija_id, korisnik_id, mjesto_id, registracija, ulaz, izlaz, cijena_po_satu, dnevni_maksimum, evidentirao_id) VALUES
(1,1,4,1,'ZG1001TT',TIMESTAMP(CURDATE() - INTERVAL 6 DAY, '08:10:00'),TIMESTAMP(CURDATE() - INTERVAL 6 DAY, '08:10:00') + INTERVAL 100 MINUTE,2.00,14.00,2),
(2,NULL,5,2,'ZG2002TT',TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '08:30:00'),TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '08:30:00') + INTERVAL 540 MINUTE,2.00,14.00,2),
(3,NULL,NULL,3,'ZG3003TT',TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '17:00:00'),TIMESTAMP(CURDATE() - INTERVAL 5 DAY, '17:00:00') + INTERVAL 55 MINUTE,2.00,14.00,2),
(4,NULL,4,9,'ZG1001TT',TIMESTAMP(CURDATE() - INTERVAL 4 DAY, '09:00:00'),TIMESTAMP(CURDATE() - INTERVAL 4 DAY, '09:00:00') + INTERVAL 130 MINUTE,1.50,10.00,2),
(5,NULL,5,10,'ZG2002TT',TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '17:15:00'),TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '17:15:00') + INTERVAL 80 MINUTE,1.50,10.00,2),
(6,NULL,NULL,15,'SK4004TT',TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '08:00:00'),TIMESTAMP(CURDATE() - INTERVAL 3 DAY, '08:00:00') + INTERVAL 240 MINUTE,1.00,6.00,2),
(7,NULL,4,1,'ZG1001TT',TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '17:30:00'),TIMESTAMP(CURDATE() - INTERVAL 2 DAY, '17:30:00') + INTERVAL 45 MINUTE,2.00,14.00,2),
(8,NULL,5,4,'ZG2002TT',TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '08:05:00'),TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '08:05:00') + INTERVAL 185 MINUTE,2.00,14.00,2),
(9,NULL,NULL,16,'SK5005TT',TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '12:00:00'),TIMESTAMP(CURDATE() - INTERVAL 1 DAY, '12:00:00') + INTERVAL 500 MINUTE,1.00,6.00,2);

-- obracun (trajanja kraca od 24 h): svaki zapoceti sat, najvise dnevni maksimum
UPDATE parkiranja
SET iznos = LEAST(GREATEST(1, CEIL(TIMESTAMPDIFF(MINUTE, ulaz, izlaz) / 60)) * cijena_po_satu,
                  COALESCE(dnevni_maksimum, 99999999))
WHERE izlaz IS NOT NULL;

-- vozila koja su trenutno na parkiralistu
INSERT INTO parkiranja (korisnik_id, mjesto_id, registracija, ulaz, cijena_po_satu, dnevni_maksimum, evidentirao_id) VALUES
(5,5,'ZG2002TT',NOW() - INTERVAL 70 MINUTE,2.00,14.00,2),
(NULL,11,'ZG6006TT',NOW() - INTERVAL 25 MINUTE,1.50,10.00,3);

INSERT INTO kategorije (id, naziv) VALUES (1,'Radovi'), (2,'Zatvaranja'), (3,'Promjene cijena'), (4,'Ostalo');

-- kategorija "Ostalo" namjerno je prazna (provjera brisanja)
INSERT INTO obavijesti (kategorija_id, autor_id, parkiraliste_id, naslov, sazetak, sadrzaj, status, objavljeno) VALUES
(1,2,1,'Radovi na ulazu u Centar','Ulaz je privremeno sužen.','<p>Zbog radova je ulaz <strong>privremeno sužen</strong>.</p>','objavljena',NOW() - INTERVAL 7 DAY),
(1,3,2,'Obnova oznaka na Kolodvoru','Obnavljaju se oznake parkirnih mjesta.','<p>Obnavljaju se oznake parkirnih mjesta.</p>','objavljena',NOW() - INTERVAL 6 DAY),
(2,2,3,'Privremeno zatvaranje u Sisku','Dio parkirališta bit će zatvoren.','<p>Dio parkirališta bit će zatvoren jedan dan.</p>','objavljena',NOW() - INTERVAL 5 DAY),
(2,1,NULL,'Planirano održavanje sustava','Kratki prekid rada rezervacija.','<p>Rezervacije nakratko neće biti dostupne.</p>','objavljena',NOW() - INTERVAL 4 DAY),
(3,1,1,'Cjenik parkirališta Centar','Pregled važećeg cjenika.','<ul><li>Sat: 2,00 EUR</li><li>Dnevni maksimum: 14,00 EUR</li></ul>','objavljena',NOW() - INTERVAL 3 DAY),
(3,3,2,'Cjenik parkirališta Kolodvor','Pregled važećeg cjenika.','<p>Sat parkiranja iznosi 1,50 EUR.</p>','objavljena',NOW() - INTERVAL 2 DAY),
(1,2,3,'Nova rasvjeta u Sisku','Postavljena je nova rasvjeta.','<p>Na parkiralištu je postavljena nova rasvjeta.</p>','objavljena',NOW() - INTERVAL 1 DAY),
(1,2,1,'Nacrt: asfaltiranje','Nacrt prvog radnika.','<p>Još nije za javnost.</p>','nacrt',NULL),
(2,3,2,'Nacrt: noćno zatvaranje','Nacrt druge radnice.','<p>Još nije za javnost.</p>','nacrt',NULL),
(3,1,3,'Povučena obavijest o cijeni','Više nije javno vidljiva.','<p>Sadržaj je povučen.</p>','povucena',NOW() - INTERVAL 10 DAY);

COMMIT;
