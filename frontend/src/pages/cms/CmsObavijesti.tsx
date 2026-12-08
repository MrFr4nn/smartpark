import { useCallback } from 'react'
import { Link } from 'react-router-dom'
import { dohvatiCmsObavijesti, izmijeniObavijest, obrisiObavijest } from '../../api/cms'
import type { CmsObavijest, StatusObavijesti } from '../../api/cms'
import Odabir from '../../components/Odabir'
import Poruke from '../../components/Poruke'
import Stanje from '../../components/Stanje'
import Stranicenje from '../../components/Stranicenje'
import { formatirajVrijeme } from '../../utils/datum'
import { useDohvat } from '../../utils/useDohvat'
import { useFiltri } from '../../utils/useFiltri'
import { useRadnja } from '../../utils/useRadnja'

const NAZIVI_STATUSA: Record<StatusObavijesti, string> = {
  nacrt: 'nacrt',
  objavljena: 'objavljena',
  povucena: 'povučena',
}

function CmsObavijesti() {
  const filtri = useFiltri()
  const status = filtri.dohvati('status')
  const pretraga = filtri.dohvati('q')
  const stranica = filtri.stranica

  const dohvat = useCallback(
    () => dohvatiCmsObavijesti({ status, pretraga, stranica }), [status, pretraga, stranica])
  const { podaci, greska, ucitavanje, osvjezi } = useDohvat(dohvat)
  const radnja = useRadnja()

  async function promijeniStatus(o: CmsObavijest, novi: StatusObavijesti, poruka: string) {
    if (await radnja.pokreni(() => izmijeniObavijest(o.id, { status: novi }), poruka)) osvjezi()
  }

  async function obrisi(o: CmsObavijest) {
    if (!window.confirm(`Trajno obrisati obavijest "${o.naslov}"? Ovo se ne može poništiti.`)) return
    if (await radnja.pokreni(() => obrisiObavijest(o.id), 'Obavijest je obrisana.')) osvjezi()
  }

  return (
    <>
      <h1>Uređivanje obavijesti</h1>
      <p><Link className="gumb" to="/cms/obavijesti/nova">Nova obavijest</Link></p>

      <div className="filtri">
        <div className="polje">
          <label htmlFor="q">Pretraga</label>
          <input id="q" type="search" value={pretraga} onChange={(e) => filtri.postavi('q', e.target.value)} />
        </div>
        <Odabir id="status" oznaka="Status" value={status} onChange={(e) => filtri.postavi('status', e.target.value)}>
          <option value="">Svi statusi</option>
          <option value="nacrt">nacrt</option>
          <option value="objavljena">objavljena</option>
          <option value="povucena">povučena</option>
        </Odabir>
      </div>

      <Poruke radnja={radnja} />
      <Stanje ucitavanje={ucitavanje} greska={greska} />

      {podaci && podaci.data.length === 0 && <p>Nema obavijesti za zadane uvjete.</p>}
      {podaci && podaci.data.length > 0 && (
        <>
          <p role="status">Ukupno: {podaci.meta.ukupno}</p>
          <div className="tablica-okvir">
            <table className="tablica">
              <thead>
                <tr><th>Naslov</th><th>Kategorija</th><th>Autor</th><th>Status</th>
                  <th>Stvoreno</th><th>Ažurirano</th><th>Radnje</th></tr>
              </thead>
              <tbody>
                {podaci.data.map((o) => (
                  <tr key={o.id}>
                    <td>{o.naslov}</td><td>{o.kategorija.naziv}</td><td>{o.autor}</td>
                    <td>{NAZIVI_STATUSA[o.status]}</td>
                    <td>{formatirajVrijeme(o.stvoreno)}</td><td>{formatirajVrijeme(o.azurirano)}</td>
                    <td>
                      <div className="gumbi">
                        <Link className="gumb" to={`/cms/obavijesti/${o.id}`}>Uredi</Link>
                        {o.status === 'objavljena' ? (
                          <button type="button" className="gumb" disabled={radnja.salje}
                            onClick={() => promijeniStatus(o, 'povucena', 'Obavijest je povučena.')}>Povuci</button>
                        ) : (
                          <button type="button" className="gumb" disabled={radnja.salje}
                            onClick={() => promijeniStatus(o, 'objavljena', 'Obavijest je objavljena.')}>Objavi</button>
                        )}
                        <button type="button" className="gumb opasno" disabled={radnja.salje}
                          onClick={() => obrisi(o)}>Obriši</button>
                      </div>
                    </td>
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

export default CmsObavijesti
