import type { Kategorija, Obavijest } from '../api/obavijesti'

// PRIVREMENO: samo objavljene obavijesti iz seed.sql, dok API nije dostupan
export const privremeneKategorije: Kategorija[] = [
  { id: 1, naziv: 'Radovi' },
  { id: 2, naziv: 'Zatvaranja' },
  { id: 3, naziv: 'Promjene cijena' },
  { id: 4, naziv: 'Ostalo' },
]

const [radovi, zatvaranja, cijene] = privremeneKategorije

export const privremeneObavijesti: Obavijest[] = [
  { id: 1, kategorija: radovi, autor: 'Rino Radnik', naslov: 'Radovi na ulazu u Centar',
    sazetak: 'Ulaz je privremeno sužen.',
    sadrzaj: '<p>Zbog radova je ulaz <strong>privremeno sužen</strong>.</p>',
    objavljeno: '2026-11-24', slika_url: null },
  { id: 2, kategorija: radovi, autor: 'Rea Radnica', naslov: 'Obnova oznaka na Kolodvoru',
    sazetak: 'Obnavljaju se oznake parkirnih mjesta.',
    sadrzaj: '<p>Obnavljaju se oznake parkirnih mjesta.</p>',
    objavljeno: '2026-11-25', slika_url: null },
  { id: 3, kategorija: zatvaranja, autor: 'Rino Radnik', naslov: 'Privremeno zatvaranje u Sisku',
    sazetak: 'Dio parkirališta bit će zatvoren.',
    sadrzaj: '<p>Dio parkirališta bit će zatvoren jedan dan.</p>',
    objavljeno: '2026-11-26', slika_url: null },
  { id: 4, kategorija: zatvaranja, autor: 'Ana Admin', naslov: 'Planirano održavanje sustava',
    sazetak: 'Kratki prekid rada rezervacija.',
    sadrzaj: '<p>Rezervacije nakratko neće biti dostupne.</p>',
    objavljeno: '2026-11-27', slika_url: null },
  { id: 5, kategorija: cijene, autor: 'Ana Admin', naslov: 'Cjenik parkirališta Centar',
    sazetak: 'Pregled važećeg cjenika.',
    sadrzaj: '<ul><li>Sat: 2,00 EUR</li><li>Dnevni maksimum: 14,00 EUR</li></ul>',
    objavljeno: '2026-11-28', slika_url: null },
  { id: 6, kategorija: cijene, autor: 'Rea Radnica', naslov: 'Cjenik parkirališta Kolodvor',
    sazetak: 'Pregled važećeg cjenika.',
    sadrzaj: '<p>Sat parkiranja iznosi 1,50 EUR.</p>',
    objavljeno: '2026-11-29', slika_url: null },
  { id: 7, kategorija: radovi, autor: 'Rino Radnik', naslov: 'Nova rasvjeta u Sisku',
    sazetak: 'Postavljena je nova rasvjeta.',
    sadrzaj: '<p>Na parkiralištu je postavljena nova rasvjeta.</p>',
    objavljeno: '2026-11-30', slika_url: null },
]
