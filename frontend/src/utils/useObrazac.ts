import { useState } from 'react'
import type { ChangeEvent, FormEvent } from 'react'
import type { Greske } from './validacija'

// zajednicka logika za prijavu i registraciju
export function useObrazac<T extends Record<string, string>>(
  pocetno: T,
  provjeri: (vrijednosti: T) => Greske,
) {
  const [vrijednosti, setVrijednosti] = useState<T>(pocetno)
  const [greske, setGreske] = useState<Greske>({})
  const [poruka, setPoruka] = useState('')

  function promjena(e: ChangeEvent<HTMLInputElement>) {
    setVrijednosti({ ...vrijednosti, [e.target.name]: e.target.value })
    setPoruka('')
  }

  function posalji(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const nove = provjeri(vrijednosti)
    setGreske(nove)
    setPoruka('')

    const prvoNeispravno = Object.keys(vrijednosti).find((kljuc) => nove[kljuc])
    if (prvoNeispravno) {
      const polje = e.currentTarget.elements.namedItem(prvoNeispravno)
      if (polje instanceof HTMLInputElement) polje.focus()
      return
    }

    // TODO: poziv API-ja kad backend bude dostupan
    setPoruka('Podaci su ispravno uneseni, ali nisu poslani: poslužitelj još nije povezan.')
  }

  return { vrijednosti, greske, poruka, promjena, posalji }
}
