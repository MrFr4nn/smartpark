import { api } from './klijent'
import type { Kategorija } from './obavijesti'

// administrator uz broj objavljenih dobiva i ukupan broj obavijesti
export type KategorijaAdmin = Kategorija & { broj_objavljenih: number; broj_obavijesti?: number }

export async function dohvatiKategorijeAdmin(): Promise<KategorijaAdmin[]> {
  return (await api<KategorijaAdmin[]>('GET', '/kategorije')).data
}

export async function stvoriKategoriju(naziv: string): Promise<void> {
  await api('POST', '/kategorije', { naziv })
}

export async function preimenujKategoriju(id: number, naziv: string): Promise<void> {
  await api('PATCH', `/kategorije/${id}`, { naziv })
}

export async function obrisiKategoriju(id: number): Promise<void> {
  await api('DELETE', `/kategorije/${id}`)
}
