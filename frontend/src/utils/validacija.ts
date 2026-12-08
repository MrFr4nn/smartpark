// Provjera u pregledniku pomaze korisniku; posluzitelj mora sve provjeriti ponovno.
export type Greske = Record<string, string>

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

function provjeriEmail(email: string): string {
  if (!email.trim()) return 'Upišite e-mail adresu.'
  if (!EMAIL.test(email.trim())) return 'E-mail adresa nije ispravna (npr. ime@primjer.hr).'
  return ''
}

// uklanja polja bez greske
function samoGreske(greske: Greske): Greske {
  return Object.fromEntries(Object.entries(greske).filter(([, poruka]) => poruka !== ''))
}

export function provjeriPrijavu(v: { email: string; lozinka: string }): Greske {
  return samoGreske({
    email: provjeriEmail(v.email),
    lozinka: v.lozinka ? '' : 'Upišite lozinku.',
  })
}

export function provjeriRegistraciju(v: {
  ime: string
  prezime: string
  email: string
  lozinka: string
  potvrda: string
}): Greske {
  let lozinka = ''
  if (v.lozinka.length < 8) lozinka = 'Lozinka mora imati najmanje 8 znakova.'
  // password_hash (bcrypt) koristi samo prva 72 bajta
  else if (new TextEncoder().encode(v.lozinka).length > 72) lozinka = 'Lozinka je preduga.'

  let potvrda = ''
  if (!v.potvrda) potvrda = 'Ponovite lozinku.'
  else if (v.potvrda !== v.lozinka) potvrda = 'Lozinke se ne podudaraju.'

  return samoGreske({
    ime: v.ime.trim() ? '' : 'Upišite ime.',
    prezime: v.prezime.trim() ? '' : 'Upišite prezime.',
    email: provjeriEmail(v.email),
    lozinka,
    potvrda,
  })
}

// nazivi polja isti su kao u API-ju (PUT /profil/lozinka), pa se greske poslužitelja prikazuju uz ista polja
export function provjeriNovuLozinku(v: { trenutna_lozinka: string; nova_lozinka: string; potvrda: string }): Greske {
  let nova = ''
  if (v.nova_lozinka.length < 8) nova = 'Lozinka mora imati najmanje 8 znakova.'
  else if (new TextEncoder().encode(v.nova_lozinka).length > 72) nova = 'Lozinka je preduga.'
  else if (v.nova_lozinka === v.trenutna_lozinka) nova = 'Nova lozinka mora se razlikovati od trenutne.'

  return samoGreske({
    trenutna_lozinka: v.trenutna_lozinka ? '' : 'Upišite trenutnu lozinku.',
    nova_lozinka: nova,
    potvrda: v.potvrda && v.potvrda === v.nova_lozinka ? '' : 'Lozinke se ne podudaraju.',
  })
}

const VRIJEME = /^([01]\d|2[0-3]):[0-5]\d$/

export type PodaciParkiralista = {
  naziv: string; adresa: string; grad: string
  geografska_sirina: string; geografska_duzina: string; radi_od: string; radi_do: string
}

// koordinate se upisuju s tockom ili zarezom (45,8131 i 45.8131)
export function broj(tekst: string): number {
  return tekst.trim() === '' ? NaN : Number(tekst.trim().replace(',', '.'))
}

export function provjeriParkiraliste(v: PodaciParkiralista): Greske {
  const sirina = broj(v.geografska_sirina)
  const duzina = broj(v.geografska_duzina)
  const radnoOk = VRIJEME.test(v.radi_od) && (VRIJEME.test(v.radi_do) || v.radi_do === '24:00')
  return samoGreske({
    naziv: v.naziv.trim().length >= 2 ? '' : 'Naziv mora imati najmanje 2 znaka.',
    adresa: v.adresa.trim() ? '' : 'Upišite adresu.',
    grad: v.grad.trim() ? '' : 'Upišite grad.',
    geografska_sirina: sirina >= -90 && sirina <= 90 ? '' : 'Širina mora biti broj od -90 do 90.',
    geografska_duzina: duzina >= -180 && duzina <= 180 ? '' : 'Dužina mora biti broj od -180 do 180.',
    radi_od: VRIJEME.test(v.radi_od) ? '' : 'Format HH:MM, npr. 06:00.',
    radi_do: !radnoOk ? 'Format HH:MM (do 24:00).' : v.radi_do <= v.radi_od ? 'Kraj mora biti nakon početka.' : '',
  })
}

export function provjeriCjenik(v: { cijena_po_satu: string; dnevni_maksimum: string; vrijedi_od: string }): Greske {
  const cijena = broj(v.cijena_po_satu)
  const maks = v.dnevni_maksimum.trim() === '' ? null : broj(v.dnevni_maksimum)
  return samoGreske({
    cijena_po_satu: cijena >= 0 ? '' : 'Upišite cijenu (0 ili više).',
    dnevni_maksimum: maks === null || maks >= 0 ? '' : 'Upišite broj (0 ili više) ili ostavite prazno.',
    vrijedi_od: v.vrijedi_od ? '' : 'Odaberite datum i vrijeme.',
  })
}
