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
