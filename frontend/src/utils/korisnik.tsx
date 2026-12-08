import { createContext, useContext, useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { dohvatiPrijavljenog } from '../api/auth'
import type { Korisnik } from '../api/auth'

type Stanje = { korisnik: Korisnik | null; postaviKorisnika: (k: Korisnik | null) => void }

const KorisnikKontekst = createContext<Stanje>({ korisnik: null, postaviKorisnika: () => {} })

// Prijavljeni korisnik dostupan svim stranicama. Sesija je u kolacicu,
// pa se pri ucitavanju aplikacije pita posluzitelj (GET /auth/ja).
export function KorisnikProvider({ children }: { children: ReactNode }) {
  const [korisnik, postaviKorisnika] = useState<Korisnik | null>(null)

  useEffect(() => {
    dohvatiPrijavljenog().then(postaviKorisnika).catch(() => postaviKorisnika(null))
  }, [])

  return <KorisnikKontekst.Provider value={{ korisnik, postaviKorisnika }}>{children}</KorisnikKontekst.Provider>
}

// oxlint-disable-next-line react/only-export-components
export function useKorisnik() {
  return useContext(KorisnikKontekst)
}
