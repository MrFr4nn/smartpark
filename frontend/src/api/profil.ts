import { api, postaviCsrfToken } from './klijent'
import type { Korisnik } from './auth'

export async function promijeniProfil(podaci: { ime: string; prezime: string }): Promise<Korisnik> {
  return (await api<Korisnik>('PATCH', '/profil', podaci)).data
}

export async function promijeniLozinku(trenutna_lozinka: string, nova_lozinka: string): Promise<void> {
  await api('PUT', '/profil/lozinka', { trenutna_lozinka, nova_lozinka })
  // poslužitelj nakon promjene lozinke obnavlja sesiju, pa CSRF token treba ponovno dohvatiti
  postaviCsrfToken(null)
}
