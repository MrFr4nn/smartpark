import { useSearchParams } from 'react-router-dom'

// Filtri popisa spremaju se u adresu (?status=nacrt&stranica=2), pa ostaju nakon povratka na stranicu.
export function useFiltri() {
  const [parametri, setParametri] = useSearchParams()

  function postavi(naziv: string, vrijednost: string) {
    const novi = new URLSearchParams(parametri)
    if (vrijednost) novi.set(naziv, vrijednost)
    else novi.delete(naziv)
    // promjena filtra vraca na prvu stranicu
    if (naziv !== 'stranica') novi.delete('stranica')
    setParametri(novi, { replace: true })
  }

  return {
    dohvati: (naziv: string) => parametri.get(naziv) ?? '',
    stranica: Number(parametri.get('stranica')) || 1,
    postavi,
  }
}
