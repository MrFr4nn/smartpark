import { api } from './klijent'
import type { Kategorija } from './obavijesti'

export type StatusObavijesti = 'nacrt' | 'objavljena' | 'povucena'

// CMS objekt obavijesti (docs/api.md, odjeljak 10)
export type CmsObavijest = {
  id: number
  naslov: string
  sazetak: string
  sadrzaj: string
  kategorija: Kategorija
  autor: string
  autor_id: number
  parkiraliste: { id: number; naziv: string } | null
  parkiraliste_id: number | null
  kategorija_id: number
  status: StatusObavijesti
  objavljeno: string | null
  stvoreno: string
  azurirano: string
  slika_url: string | null
}

export type CmsUpit = { status: string; pretraga: string; stranica: number }

export type CmsStranica = {
  data: CmsObavijest[]
  meta: { stranica: number; ukupno_stranica: number; ukupno: number }
}

export type PodaciObavijesti = {
  naslov: string
  sazetak: string
  sadrzaj: string
  kategorija_id: number
  parkiraliste_id: number | null
  status: StatusObavijesti
}

export async function dohvatiCmsObavijesti(upit: CmsUpit): Promise<CmsStranica> {
  const parametri = new URLSearchParams({ stranica: String(upit.stranica), po_stranici: '10' })
  if (upit.status) parametri.set('status', upit.status)
  if (upit.pretraga.trim()) parametri.set('pretraga', upit.pretraga.trim())
  const odgovor = await api<CmsObavijest[]>('GET', `/cms/obavijesti?${parametri}`)
  return { data: odgovor.data, meta: odgovor.meta as CmsStranica['meta'] }
}

export async function dohvatiCmsObavijest(id: number): Promise<CmsObavijest> {
  return (await api<CmsObavijest>('GET', `/cms/obavijesti/${id}`)).data
}

export async function stvoriObavijest(podaci: PodaciObavijesti): Promise<CmsObavijest> {
  return (await api<CmsObavijest>('POST', '/obavijesti', podaci)).data
}

export async function izmijeniObavijest(id: number, podaci: Partial<PodaciObavijesti>): Promise<CmsObavijest> {
  return (await api<CmsObavijest>('PATCH', `/obavijesti/${id}`, podaci)).data
}

export async function obrisiObavijest(id: number): Promise<void> {
  await api('DELETE', `/obavijesti/${id}`)
}

// upload ili zamjena slike (multipart/form-data, polje "slika")
export async function postaviSliku(id: number, datoteka: File): Promise<void> {
  const forma = new FormData()
  forma.append('slika', datoteka)
  await api('POST', `/obavijesti/${id}/slika`, forma)
}

export async function ukloniSliku(id: number): Promise<void> {
  await api('DELETE', `/obavijesti/${id}/slika`)
}
