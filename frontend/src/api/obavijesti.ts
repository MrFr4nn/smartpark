import { privremeneKategorije, privremeneObavijesti } from '../data/privremeneObavijesti'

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

// TODO: sve tri funkcije zamijeniti pozivima API-ja.
// Filtriranje i stranicenje tada obavlja posluzitelj.
export async function dohvatiObavijesti(upit: Upit): Promise<StranicaObavijesti> {
  const pojam = upit.pretraga.trim().toLocaleLowerCase('hr')
  const filtrirane = privremeneObavijesti
    .filter((o) => upit.kategorijaId === null || o.kategorija.id === upit.kategorijaId)
    .filter((o) => {
      const tekst = `${o.naslov} ${o.sadrzaj.replace(/<[^>]*>/g, ' ')}`
      return tekst.toLocaleLowerCase('hr').includes(pojam)
    })
    .sort((a, b) => b.objavljeno.localeCompare(a.objavljeno))

  const ukupnoStranica = Math.max(1, Math.ceil(filtrirane.length / PO_STRANICI))
  const stranica = Math.min(Math.max(1, upit.stranica), ukupnoStranica)
  const pocetak = (stranica - 1) * PO_STRANICI

  return {
    data: filtrirane.slice(pocetak, pocetak + PO_STRANICI),
    meta: { stranica, ukupno_stranica: ukupnoStranica, ukupno: filtrirane.length },
  }
}

export async function dohvatiObavijest(id: number): Promise<Obavijest | null> {
  return privremeneObavijesti.find((o) => o.id === id) ?? null
}

export async function dohvatiKategorije(): Promise<Kategorija[]> {
  return privremeneKategorije
}
