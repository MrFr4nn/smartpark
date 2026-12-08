import { useCallback } from 'react'
import { dohvatiDnevnik } from '../../api/dnevnik'
import Odabir from '../../components/Odabir'
import Stanje from '../../components/Stanje'
import Stranicenje from '../../components/Stranicenje'
import { formatirajVrijeme } from '../../utils/datum'
import { useDohvat } from '../../utils/useDohvat'
import { useFiltri } from '../../utils/useFiltri'

const ENTITETI = ['korisnik', 'parkiraliste', 'mjesto', 'cjenik', 'kategorija', 'obavijest', 'rezervacija']

function Dnevnik() {
  const filtri = useFiltri()
  const entitet = filtri.dohvati('entitet')
  const stranica = filtri.stranica
  const dohvat = useCallback(() => dohvatiDnevnik({ entitet, stranica }), [entitet, stranica])
  const { podaci, greska, ucitavanje } = useDohvat(dohvat)

  return (
    <>
      <h1>Dnevnik aktivnosti</h1>
      <div className="filtri">
        <Odabir id="entitet" oznaka="Vrsta zapisa" value={entitet} onChange={(e) => filtri.postavi('entitet', e.target.value)}>
          <option value="">Sve</option>
          {ENTITETI.map((e) => <option key={e} value={e}>{e}</option>)}
        </Odabir>
      </div>
      <Stanje ucitavanje={ucitavanje} greska={greska} />
      {podaci && podaci.data.length === 0 && <p>Nema zapisa.</p>}
      {podaci && podaci.data.length > 0 && (
        <>
          <div className="tablica-okvir">
            <table className="tablica siroka">
              <thead><tr><th>Vrijeme</th><th>Administrator</th><th>Radnja</th><th>Zapis</th></tr></thead>
              <tbody>
                {podaci.data.map((z) => (
                  <tr key={z.id}>
                    <td>{formatirajVrijeme(z.stvoreno)}</td>
                    <td>{z.korisnik ? `${z.korisnik.ime} ${z.korisnik.prezime}` : '—'}</td>
                    <td>{z.radnja}</td><td>{z.entitet} #{z.entitet_id ?? '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Stranicenje stranica={podaci.meta.stranica} ukupnoStranica={podaci.meta.ukupno_stranica}
            naPromjenu={(s) => filtri.postavi('stranica', String(s))} />
        </>
      )}
    </>
  )
}

export default Dnevnik
