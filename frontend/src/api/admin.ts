import { api, dohvatiIliNull } from './klijent'
import type { Parkiraliste } from './parkiralista'

export type ParkiralisteAdmin = Parkiraliste & { aktivno: boolean }
export type Mjesto = { id: number; oznaka: string; tip: string; aktivno: boolean; stanje: string }
export type Cjenik = {
  id: number; cijena_po_satu: number; dnevni_maksimum: number | null
  vrijedi_od: string; vrijedi_do: string | null; vazeci: boolean
}
export type PodaciParkiralista = {
  naziv: string; adresa: string; grad: string
  geografska_sirina: number; geografska_duzina: number; radi_od: string; radi_do: string
}

// sva=1: administrator vidi i deaktivirana parkiralista
export async function dohvatiSvaParkiralista(): Promise<ParkiralisteAdmin[]> {
  return (await api<ParkiralisteAdmin[]>('GET', '/parkiralista?sva=1&po_stranici=100')).data
}
export const dohvatiParkiralisteAdmin = (id: number) => dohvatiIliNull<ParkiralisteAdmin>(`/parkiralista/${id}`)

export async function stvoriParkiraliste(podaci: PodaciParkiralista): Promise<ParkiralisteAdmin> {
  return (await api<ParkiralisteAdmin>('POST', '/parkiralista', podaci)).data
}
export async function urediParkiraliste(id: number, podaci: Partial<PodaciParkiralista> & { aktivno?: boolean }) {
  return (await api<ParkiralisteAdmin>('PATCH', `/parkiralista/${id}`, podaci)).data
}
// DELETE samo deaktivira parkiraliste (povijest ostaje sacuvana)
export async function deaktivirajParkiraliste(id: number) {
  await api('DELETE', `/parkiralista/${id}`)
}

export async function dohvatiMjesta(id: number): Promise<Mjesto[]> {
  return (await api<Mjesto[]>('GET', `/parkiralista/${id}/mjesta`)).data
}
export async function dodajMjesto(id: number, oznaka: string, tip: string) {
  return (await api<Mjesto>('POST', `/parkiralista/${id}/mjesta`, { oznaka, tip })).data
}
export async function urediMjesto(id: number, podaci: { oznaka?: string; tip?: string; aktivno?: boolean }) {
  return (await api<Mjesto>('PATCH', `/mjesta/${id}`, podaci)).data
}

export async function dohvatiCjenike(id: number): Promise<Cjenik[]> {
  return (await api<Cjenik[]>('GET', `/parkiralista/${id}/cjenici`)).data
}
export async function dodajCjenik(
  id: number, podaci: { cijena_po_satu: number; dnevni_maksimum: number | null; vrijedi_od: string },
) {
  return (await api<Cjenik>('POST', `/parkiralista/${id}/cjenici`, podaci)).data
}
