import { useState } from 'react'
import type { ChangeEvent, FormEvent } from 'react'
import { ApiGreska } from '../api/klijent'
import type { Greske } from './validacija'

// zajednicka logika za prijavu i registraciju:
// provjera u pregledniku, zatim slanje posluzitelju i prikaz njegovih gresaka uz polja
export function useObrazac<T extends Record<string, string>>(
  pocetno: T,
  provjeri: (vrijednosti: T) => Greske,
  posaljiPosluzitelju: (vrijednosti: T) => Promise<string>,
) {
  const [vrijednosti, setVrijednosti] = useState<T>(pocetno)
  const [greske, setGreske] = useState<Greske>({})
  const [poruka, setPoruka] = useState('')
  const [salje, setSalje] = useState(false)

  function promjena(e: ChangeEvent<HTMLInputElement>) {
    setVrijednosti({ ...vrijednosti, [e.target.name]: e.target.value })
    setPoruka('')
  }

  async function posalji(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const obrazac = e.currentTarget
    const nove = provjeri(vrijednosti)
    setGreske(nove)
    setPoruka('')

    const prvoNeispravno = Object.keys(vrijednosti).find((kljuc) => nove[kljuc])
    if (prvoNeispravno) {
      const polje = obrazac.elements.namedItem(prvoNeispravno)
      if (polje instanceof HTMLInputElement) polje.focus()
      return
    }

    setSalje(true)
    try {
      setPoruka(await posaljiPosluzitelju(vrijednosti))
    } catch (greska) {
      if (greska instanceof ApiGreska) {
        setGreske(greska.polja)
        setPoruka(greska.message)
      } else {
        setPoruka('Poslužitelj trenutno nije dostupan. Pokušajte kasnije.')
      }
    } finally {
      setSalje(false)
    }
  }

  return { vrijednosti, greske, poruka, salje, promjena, posalji }
}
