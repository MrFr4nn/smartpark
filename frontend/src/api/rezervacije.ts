import { api } from './klijent'

export type StatusRezervacije = 'aktivna' | 'otkazana' | 'iskoristena' | 'istekla'

export type Rezervacija = {
  id: number
  korisnik: { id: number; ime: string; prezime: string }
  parkiraliste: { id: number; naziv: string }
  mjesto: { id: number; oznaka: string; tip: string }
  pocetak: string
  kraj: string
  status: StatusRezervacije
  procijenjena_cijena: number
  moze_se_otkazati: boolean
  stvoreno: string
}

export type Meta = { stranica: number; ukupno_stranica: number; ukupno: number }

export type Dostupnost = {
  unutar_radnog_vremena: boolean
  ukupno: number
  slobodno: number
  slobodna_mjesta: { id: number; oznaka: string; tip: string }[]
  procijenjena_cijena: number
}

// korisnik dobiva samo svoje rezervacije, radnik i administrator sve (odluku donosi poslužitelj)
export async function dohvatiRezervacije(
  upit: { status?: string; stranica?: number; poStranici?: number; parkiralisteId?: string; od?: string; do?: string },
): Promise<{ data: Rezervacija[]; meta: Meta }> {
  const parametri = new URLSearchParams({
    stranica: String(upit.stranica ?? 1), po_stranici: String(upit.poStranici ?? 10),
  })
  if (upit.status) parametri.set('status', upit.status)
  if (upit.parkiralisteId) parametri.set('parkiraliste_id', upit.parkiralisteId)
  if (upit.od) parametri.set('od', upit.od)
  if (upit.do) parametri.set('do', upit.do)
  const odgovor = await api<Rezervacija[]>('GET', `/rezervacije?${parametri}`)
  return { data: odgovor.data, meta: odgovor.meta as unknown as Meta }
}

export async function dohvatiDostupnost(
  parkiralisteId: number, od: string, doKraja: string, tip: string,
): Promise<Dostupnost> {
  const parametri = new URLSearchParams({ od, do: doKraja })
  if (tip) parametri.set('tip', tip)
  return (await api<Dostupnost>('GET', `/parkiralista/${parkiralisteId}/dostupnost?${parametri}`)).data
}

export type NovaRezervacija = {
  parkiraliste_id: number
  mjesto_id: number
  pocetak: string
  kraj: string
}

export async function stvoriRezervaciju(podaci: NovaRezervacija): Promise<Rezervacija> {
  return (await api<Rezervacija>('POST', '/rezervacije', podaci)).data
}

export async function otkaziRezervaciju(id: number): Promise<void> {
  await api('POST', `/rezervacije/${id}/otkazivanje`)
}
