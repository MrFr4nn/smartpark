import { api } from './klijent'
import type { Meta } from './rezervacije'

export type Zapis = {
  id: number
  korisnik: { id: number; ime: string; prezime: string } | null
  radnja: string
  entitet: string
  entitet_id: number | null
  stvoreno: string
}

export async function dohvatiDnevnik(
  upit: { entitet?: string; stranica?: number },
): Promise<{ data: Zapis[]; meta: Meta }> {
  const parametri = new URLSearchParams({ stranica: String(upit.stranica ?? 1), po_stranici: '20' })
  if (upit.entitet) parametri.set('entitet', upit.entitet)
  const odgovor = await api<Zapis[]>('GET', `/dnevnik?${parametri}`)
  return { data: odgovor.data, meta: odgovor.meta as unknown as Meta }
}
