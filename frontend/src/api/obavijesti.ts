import { api, dohvatiIliNull } from './klijent'

export type Kategorija = { id: number; naziv: string }

export type Obavijest = {
  id: number
  naslov: string
  sazetak: string
  sadrzaj: string // HTML iz rich text editora
  kategorija: Kategorija
  autor: string
  objavljeno: string
  slika_url: string | null
}

export type Upit = { pretraga: string; kategorijaId: number | null; stranica: number }

export type StranicaObavijesti = {
  data: Obavijest[]
  meta: { stranica: number; ukupno_stranica: number; ukupno: number }
}

const PO_STRANICI = 5

// Filtriranje i stranicenje obavlja posluzitelj; javni API vraca samo objavljene obavijesti.
export async function dohvatiObavijesti(upit: Upit): Promise<StranicaObavijesti> {
  const parametri = new URLSearchParams({ stranica: String(upit.stranica), po_stranici: String(PO_STRANICI) })
  if (upit.pretraga.trim()) parametri.set('pretraga', upit.pretraga.trim())
  if (upit.kategorijaId !== null) parametri.set('kategorija_id', String(upit.kategorijaId))

  const odgovor = await api<Obavijest[]>('GET', `/obavijesti?${parametri}`)
  return { data: odgovor.data, meta: odgovor.meta as StranicaObavijesti['meta'] }
}

export async function dohvatiObavijest(id: number): Promise<Obavijest | null> {
  return dohvatiIliNull<Obavijest>(`/obavijesti/${id}`)
}

export async function dohvatiKategorije(): Promise<Kategorija[]> {
  return (await api<Kategorija[]>('GET', '/kategorije')).data
}
