import { useCallback } from 'react'
import { dohvatiParkiralista } from '../../api/parkiralista'
import { dohvatiRezervacije, otkaziRezervaciju } from '../../api/rezervacije'
import Odabir from '../../components/Odabir'
import Polje from '../../components/Polje'
import Poruke from '../../components/Poruke'
import Stanje from '../../components/Stanje'
import Stranicenje from '../../components/Stranicenje'
import { formatirajVrijeme } from '../../utils/datum'
import { novac } from '../../utils/format'
import { useDohvat } from '../../utils/useDohvat'
import { useFiltri } from '../../utils/useFiltri'
import { useRadnja } from '../../utils/useRadnja'

function Rezervacije() {
  const filtri = useFiltri()
  const status = filtri.dohvati('status')
  const parkiralisteId = filtri.dohvati('parkiraliste')
  const od = filtri.dohvati('od')
  const doDatuma = filtri.dohvati('do')
  const stranica = filtri.stranica
  const neispravno = od !== '' && doDatuma !== '' && doDatuma < od

  const parkiralista = useDohvat(dohvatiParkiralista)
  const dohvat = useCallback(
    () => dohvatiRezervacije({ status, parkiralisteId, od, do: neispravno ? '' : doDatuma, stranica, poStranici: 15 }),
    [status, parkiralisteId, od, doDatuma, neispravno, stranica],
  )
  const { podaci, greska, ucitavanje, osvjezi } = useDohvat(dohvat)
  const radnja = useRadnja()

  async function otkazi(id: number) {
    if (!window.confirm('Otkazati rezervaciju?')) return
    if (await radnja.pokreni(() => otkaziRezervaciju(id), 'Rezervacija je otkazana.')) osvjezi()
  }

  return (
    <>
      <h1>Sve rezervacije</h1>
      <div className="filtri">
        <Odabir id="status" oznaka="Status" value={status} onChange={(e) => filtri.postavi('status', e.target.value)}>
          <option value="">Svi statusi</option>
          <option value="aktivna">aktivna</option>
          <option value="iskoristena">iskorištena</option>
          <option value="otkazana">otkazana</option>
          <option value="istekla">istekla</option>
        </Odabir>
        <Odabir id="parkiraliste" oznaka="Parkiralište" value={parkiralisteId}
          onChange={(e) => filtri.postavi('parkiraliste', e.target.value)}>
          <option value="">Sva parkirališta</option>
          {parkiralista.podaci?.map((p) => <option key={p.id} value={p.id}>{p.naziv}</option>)}
        </Odabir>
        <Polje id="od" oznaka="Početak od" type="date" value={od} onChange={(e) => filtri.postavi('od', e.target.value)} />
        <Polje id="do" oznaka="Početak do" type="date" value={doDatuma} onChange={(e) => filtri.postavi('do', e.target.value)}
          greska={neispravno ? 'Mora biti isti ili kasniji od početnog datuma.' : ''} />
      </div>
      <Poruke radnja={radnja} />
      <Stanje ucitavanje={ucitavanje} greska={greska} />
      {podaci && podaci.data.length === 0 && <p>Nema rezervacija za odabrane filtre.</p>}
      {podaci && podaci.data.length > 0 && (
        <>
          <p>Ukupno: {podaci.meta.ukupno}</p>
          <div className="tablica-okvir">
            <table className="tablica siroka">
              <thead>
                <tr><th>#</th><th>Korisnik</th><th>Parkiralište</th><th>Mjesto</th><th>Od</th><th>Do</th><th>Procjena</th><th>Status</th><th>Radnja</th></tr>
              </thead>
              <tbody>
                {podaci.data.map((r) => (
                  <tr key={r.id}>
                    <td>{r.id}</td><td>{r.korisnik.ime} {r.korisnik.prezime}</td>
                    <td>{r.parkiraliste.naziv}</td><td>{r.mjesto.oznaka}</td>
                    <td>{formatirajVrijeme(r.pocetak)}</td><td>{formatirajVrijeme(r.kraj)}</td>
                    <td>{novac(r.procijenjena_cijena)}</td><td>{r.status}</td>
                    <td>
                      {r.moze_se_otkazati && (
                        <button type="button" className="gumb opasno" disabled={radnja.salje}
                          onClick={() => otkazi(r.id)}>Otkaži</button>
                      )}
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

export default Rezervacije
