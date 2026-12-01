import { privremenaParkiralista } from '../data/privremenaParkiralista'

// nazivi polja odgovaraju stupcima tablice "parkiralista"
export type Parkiraliste = {
  id: number
  naziv: string
  adresa: string
  grad: string
  geografska_sirina: number | null
  geografska_duzina: number | null
  radi_od: string
  radi_do: string
}

// Jedino mjesto s kojeg stranice dobivaju parkiralista.
// TODO: zamijeniti pozivom GET /api/v1/parkiralista i obrisati privremene podatke.
export async function dohvatiParkiralista(): Promise<Parkiraliste[]> {
  return privremenaParkiralista
}
