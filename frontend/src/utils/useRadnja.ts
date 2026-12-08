import { useState } from 'react'
import { ApiGreska, porukaGreske } from '../api/klijent'

// Zajednicko za svako spremanje i brisanje: blokada dvostrukog slanja
// te poruka o uspjehu ili gresci (i greske pojedinih polja koje vrati posluzitelj).
export function useRadnja() {
  const [salje, setSalje] = useState(false)
  const [uspjeh, setUspjeh] = useState('')
  const [greska, setGreska] = useState('')
  const [polja, setPolja] = useState<Record<string, string>>({})

  async function pokreni(radnja: () => Promise<unknown>, porukaUspjeha: string): Promise<boolean> {
    if (salje) return false
    setSalje(true)
    setUspjeh('')
    setGreska('')
    setPolja({})
    try {
      await radnja()
      setUspjeh(porukaUspjeha)
      return true
    } catch (e) {
      setGreska(porukaGreske(e))
      if (e instanceof ApiGreska) setPolja(e.polja)
      return false
    } finally {
      setSalje(false)
    }
  }

  return { salje, uspjeh, greska, polja, pokreni }
}
