import { api, dohvatiIliNull } from './klijent'


export type Parkiraliste = {
  id: number
  naziv: string
  adresa: string
  grad: string
  geografska_sirina: number | null
  geografska_duzina: number | null
  radi_od: string
  radi_do: string
  otvoreno_sada: boolean
  broj_mjesta: number
  slobodno_mjesta: number
  cijena_po_satu: number | null
  dnevni_maksimum: number | null
}

export type Prognoza = {
  dohvaceno: string
  zastarjelo: boolean
  trenutno: { temperatura: number; oborine: number; vjetar: number; opis: string }
  izvor: string
}

export async function dohvatiParkiralista(): Promise<Parkiraliste[]> {
  return (await api<Parkiraliste[]>('GET', '/parkiralista?po_stranici=100')).data
}

export async function dohvatiParkiraliste(id: number): Promise<Parkiraliste | null> {
  return dohvatiIliNull<Parkiraliste>(`/parkiralista/${id}`)
}

export async function dohvatiPrognozu(id: number): Promise<Prognoza> {
  return (await api<Prognoza>('GET', `/parkiralista/${id}/vrijeme`)).data
}
