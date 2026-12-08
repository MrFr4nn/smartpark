import { api } from './klijent'
import type { Korisnik } from './auth'

export type KorisnikAdmin = Korisnik & { aktivan: boolean; stvoreno: string }

export type KorisniciUpit = { pretraga: string; uloga: string; aktivan: string; stranica: number }

export type KorisniciStranica = {
  data: KorisnikAdmin[]
  meta: { stranica: number; ukupno_stranica: number; ukupno: number }
}

export async function dohvatiKorisnike(upit: KorisniciUpit): Promise<KorisniciStranica> {
  const parametri = new URLSearchParams({ stranica: String(upit.stranica), po_stranici: '10' })
  if (upit.pretraga.trim()) parametri.set('pretraga', upit.pretraga.trim())
  if (upit.uloga) parametri.set('uloga', upit.uloga)
  if (upit.aktivan) parametri.set('aktivan', upit.aktivan)
  const odgovor = await api<KorisnikAdmin[]>('GET', `/korisnici?${parametri}`)
  return { data: odgovor.data, meta: odgovor.meta as KorisniciStranica['meta'] }
}

export async function izmijeniKorisnika(
  id: number,
  izmjene: { uloga?: Korisnik['uloga']; aktivan?: boolean },
): Promise<void> {
  await api('PATCH', `/korisnici/${id}`, izmjene)
}
