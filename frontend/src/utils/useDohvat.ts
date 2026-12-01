import { useEffect, useState } from 'react'

type Stanje<T> = {
  izvor: (() => Promise<T>) | null
  podaci: T | null
  greska: boolean
}

// Zajednicko ucitavanje podataka: ucitavanje, greska i rezultat.
// Funkciju "dohvat" treba omotati u useCallback (ili definirati izvan komponente).
export function useDohvat<T>(dohvat: () => Promise<T>) {
  const [stanje, setStanje] = useState<Stanje<T>>({ izvor: null, podaci: null, greska: false })

  useEffect(() => {
    let odbaceno = false // zanemaruje odgovor starog zahtjeva

    dohvat()
      .then((podaci) => {
        if (!odbaceno) setStanje({ izvor: dohvat, podaci, greska: false })
      })
      .catch(() => {
        if (!odbaceno) setStanje({ izvor: dohvat, podaci: null, greska: true })
      })

    return () => {
      odbaceno = true
    }
  }, [dohvat])

  const ucitavanje = stanje.izvor !== dohvat
  return { podaci: stanje.podaci, greska: !ucitavanje && stanje.greska, ucitavanje }
}
