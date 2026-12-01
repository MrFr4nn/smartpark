import { useCallback } from 'react'
import { useSearchParams } from 'react-router-dom'
import KarticaObavijesti from '../components/KarticaObavijesti'
import { dohvatiKategorije, dohvatiObavijesti } from '../api/obavijesti'
import { useDohvat } from '../utils/useDohvat'

function Obavijesti() {
  // filtri su u adresi, pa se zadrzavaju nakon povratka s detalja
  const [parametri, setParametri] = useSearchParams()
  const pretraga = parametri.get('q') ?? ''
  const kategorija = parametri.get('kategorija') ?? ''
  const stranica = Number(parametri.get('stranica')) || 1

  const dohvat = useCallback(
    () =>
      dohvatiObavijesti({
        pretraga,
        kategorijaId: kategorija ? Number(kategorija) : null,
        stranica,
      }),
    [pretraga, kategorija, stranica],
  )
  const { podaci, greska, ucitavanje } = useDohvat(dohvat)
  const kategorije = useDohvat(dohvatiKategorije)

  function postavi(naziv: string, vrijednost: string) {
    const novi = new URLSearchParams(parametri)
    if (vrijednost) novi.set(naziv, vrijednost)
    else novi.delete(naziv)
    // promjena filtra vraca na prvu stranicu
    if (naziv !== 'stranica') novi.delete('stranica')
    setParametri(novi, { replace: true })
  }

  return (
    <>
      <h1>Obavijesti</h1>
      <p className="napomena">Prikazani su privremeni demonstracijski podaci. Sustav još nije povezan s bazom.</p>

      <div className="filtri">
        <div className="polje">
          <label htmlFor="q">Pretraga po naslovu ili sadržaju</label>
          <input id="q" type="search" value={pretraga} onChange={(e) => postavi('q', e.target.value)} />
        </div>
        <div className="polje">
          <label htmlFor="kategorija">Kategorija</label>
          <select id="kategorija" value={kategorija} onChange={(e) => postavi('kategorija', e.target.value)}>
            <option value="">Sve kategorije</option>
            {kategorije.podaci?.map((k) => (
              <option key={k.id} value={k.id}>{k.naziv}</option>
            ))}
          </select>
        </div>
      </div>
      {kategorije.greska && <p className="greska">Kategorije trenutno nisu dostupne.</p>}

      {ucitavanje && <p role="status">Učitavanje…</p>}
      {greska && <p role="alert" className="greska">Obavijesti trenutno nije moguće dohvatiti.</p>}

      {!ucitavanje && podaci && (
        <>
          <p role="status">Pronađeno: {podaci.meta.ukupno}</p>
          {podaci.data.length === 0 ? (
            <p>Nema obavijesti za zadane uvjete.</p>
          ) : (
            <div className="popis">
              {podaci.data.map((o) => (
                <KarticaObavijesti key={o.id} obavijest={o} />
              ))}
            </div>
          )}

          {podaci.meta.ukupno_stranica > 1 && (
            <nav className="stranicenje" aria-label="Stranice obavijesti">
              <button type="button" className="gumb" disabled={podaci.meta.stranica === 1}
                onClick={() => postavi('stranica', String(podaci.meta.stranica - 1))}>
                Prethodna
              </button>
              <span>Stranica {podaci.meta.stranica} od {podaci.meta.ukupno_stranica}</span>
              <button type="button" className="gumb"
                disabled={podaci.meta.stranica === podaci.meta.ukupno_stranica}
                onClick={() => postavi('stranica', String(podaci.meta.stranica + 1))}>
                Sljedeća
              </button>
            </nav>
          )}
        </>
      )}
    </>
  )
}

export default Obavijesti
