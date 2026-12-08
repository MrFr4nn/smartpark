import { api } from './klijent'
import type { Meta } from './rezervacije'

export type Parkiranje = {
  id: number
  rezervacija_id: number | null
  korisnik: { id: number; ime: string; prezime: string } | null
  parkiraliste: { id: number; naziv: string }
  mjesto: { id: number; oznaka: string }
  registracija: string
  ulaz: string
  izlaz: string | null
  trajanje_min: number | null
  cijena_po_satu: number
  dnevni_maksimum: number | null
  iznos: number | null
  trenutni_iznos: number | null
}

export type Troskovi = {
  ukupno: number
  broj_parkiranja: number
  po_mjesecima: { mjesec: string; broj_parkiranja: number; iznos: number }[]
}

// korisnik vidi svoju povijest, radnik i administrator sva parkiranja
export async function dohvatiParkiranja(
  upit: { stanje?: 'aktivno' | 'zavrseno'; stranica?: number; poStranici?: number },
): Promise<{ data: Parkiranje[]; meta: Meta & { ukupni_iznos?: number } }> {
  const parametri = new URLSearchParams({
    stranica: String(upit.stranica ?? 1), po_stranici: String(upit.poStranici ?? 10),
  })
  if (upit.stanje) parametri.set('stanje', upit.stanje)
  const odgovor = await api<Parkiranje[]>('GET', `/parkiranja?${parametri}`)
  return { data: odgovor.data, meta: odgovor.meta as unknown as Meta & { ukupni_iznos?: number } }
}

export async function dohvatiTroskove(): Promise<Troskovi> {
  return (await api<Troskovi>('GET', '/parkiranja/troskovi')).data
}

export type Ulaz = { registracija: string } & ({ rezervacija_id: number } | { mjesto_id: number })

export async function evidentirajUlaz(podaci: Ulaz): Promise<Parkiranje> {
  return (await api<Parkiranje>('POST', '/parkiranja', podaci)).data
}

// poslužitelj sam izracuna i vrati iznos
export async function evidentirajIzlaz(id: number): Promise<Parkiranje> {
  return (await api<Parkiranje>('POST', `/parkiranja/${id}/izlaz`)).data
}
