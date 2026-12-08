import { api } from './klijent'

export type Zauzetost = {
  parkiraliste: { id: number; naziv: string }
  broj_parkiranja: number
  ukupno_sati: number
  prosjecno_trajanje_min: number
  broj_rezervacija: number
  iskoristenost_posto: number
}

export type Prihodi = {
  ukupno: number
  razdoblja: { razdoblje: string; broj_parkiranja: number; iznos: number }[]
  po_parkiralistima: { parkiraliste: { id: number; naziv: string }; iznos: number }[]
}

export type Potraznja = {
  po_satima: { sat: number; ulasci: number; rezervacije: number }[]
  po_danima: { dan: number; naziv: string; ulasci: number; rezervacije: number }[]
  najveca_potraznja: { sat: number; dan: string } | null
}

export type Statistika = {
  od: string
  do: string
  zauzetost: Zauzetost[]
  prihodi: Prihodi
  potraznja: Potraznja
}

// bez od/do poslužitelj uzima zadnjih 30 dana
export async function dohvatiStatistiku(od: string, doDatuma: string): Promise<Statistika> {
  const parametri = new URLSearchParams()
  if (od) parametri.set('od', od)
  if (doDatuma) parametri.set('do', doDatuma)
  const upit = parametri.toString() ? `?${parametri}` : ''

  const [zauzetost, prihodi, potraznja] = await Promise.all([
    api<Zauzetost[]>('GET', `/statistika/zauzetost${upit}`),
    api<Prihodi>('GET', `/statistika/prihodi${upit}`),
    api<Potraznja>('GET', `/statistika/potraznja${upit}`),
  ])
  const meta = zauzetost.meta as unknown as { od: string; do: string }
  return { od: meta.od, do: meta.do, zauzetost: zauzetost.data, prihodi: prihodi.data, potraznja: potraznja.data }
}
