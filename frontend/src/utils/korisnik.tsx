import { createContext, useContext, useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { dohvatiPrijavljenog } from '../api/auth'
import type { Korisnik } from '../api/auth'

type Stanje = { korisnik: Korisnik | null; postaviKorisnika: (k: Korisnik | null) => void }

const KorisnikKontekst = createContext<Stanje>({ korisnik: null, postaviKorisnika: () => {} })

export function KorisnikProvider({ children }: { children: ReactNode }) {
  const [korisnik, postaviKorisnika] = useState<Korisnik | null>(null)

  useEffect(() => {
    dohvatiPrijavljenog().then(postaviKorisnika).catch(() => postaviKorisnika(null))
  }, [])

  return <KorisnikKontekst.Provider value={{ korisnik, postaviKorisnika }}>{children}</KorisnikKontekst.Provider>
}

export function useKorisnik() {
  return useContext(KorisnikKontekst)
}
