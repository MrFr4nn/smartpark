import { api, ApiGreska, postaviCsrfToken } from './klijent'

export type Korisnik = {
  id: number
  ime: string
  prezime: string
  email: string
  uloga: 'korisnik' | 'radnik' | 'administrator'
}

// trenutno prijavljeni korisnik ili null (poziva se pri pokretanju aplikacije)
export async function dohvatiPrijavljenog(): Promise<Korisnik | null> {
  try {
    return (await api<Korisnik>('GET', '/auth/ja')).data
  } catch (e) {
    if (e instanceof ApiGreska && (e.status === 401 || e.status === 403)) return null
    throw e
  }
}

export async function prijavi(email: string, lozinka: string): Promise<Korisnik> {
  const odgovor = await api<{ korisnik: Korisnik; csrf_token: string }>('POST', '/auth/prijava', { email, lozinka })
  postaviCsrfToken(odgovor.data.csrf_token) // nakon prijave posluzitelj izdaje novi token
  return odgovor.data.korisnik
}

export async function registriraj(podaci: { ime: string; prezime: string; email: string; lozinka: string }) {
  await api('POST', '/auth/registracija', podaci)
}

export async function odjavi() {
  await api('POST', '/auth/odjava')
  postaviCsrfToken(null)
}
