import { useCallback, useState } from 'react'
import { dohvatiStatistiku } from '../../api/statistika'
import Polje from '../../components/Polje'
import Stanje from '../../components/Stanje'
import { novac } from '../../utils/format'
import { useDohvat } from '../../utils/useDohvat'

// stupac je samo vizualni dodatak, broj je uvijek ispisan i kao tekst
function Stupac({ vrijednost, najvise }: { vrijednost: number; najvise: number }) {
  return <div className="stupac" aria-hidden="true" style={{ width: `${(vrijednost / (najvise || 1)) * 100}%` }} />
}

function Statistika() {
  const [od, setOd] = useState('')
  const [doDatuma, setDo] = useState('')
  const neispravno = od !== '' && doDatuma !== '' && doDatuma < od
  const dohvat = useCallback(() => dohvatiStatistiku(neispravno ? '' : od, neispravno ? '' : doDatuma), [od, doDatuma, neispravno])
  const { podaci: s, greska, ucitavanje } = useDohvat(dohvat)

  const najviseParkiranja = Math.max(0, ...(s?.zauzetost.map((z) => z.broj_parkiranja) ?? []))
  const najviseUlazaka = Math.max(0, ...(s?.potraznja.po_satima.map((x) => x.ulasci) ?? []))
  const satiSUlascima = s?.potraznja.po_satima.filter((x) => x.ulasci > 0 || x.rezervacije > 0) ?? []
  const najviseDan = Math.max(0, ...(s?.potraznja.po_danima.map((d) => d.ulasci) ?? []))

  return (
    <>
      <h1>Statistika i izvještaji</h1>
      <p>Bez odabira datuma prikazuje se zadnjih 30 dana.</p>
      <div className="filtri">
        <Polje id="od" oznaka="Od datuma" type="date" value={od} onChange={(e) => setOd(e.target.value)} />
        <Polje id="do" oznaka="Do datuma" type="date" value={doDatuma} onChange={(e) => setDo(e.target.value)}
          greska={neispravno ? 'Mora biti isti ili kasniji od početnog datuma.' : ''} />
      </div>
      <Stanje ucitavanje={ucitavanje} greska={greska} />

      {s && (
        <>
          <p>Razdoblje: {s.od} do {s.do} · Naplaćeni prihod: <strong>{novac(s.prihodi.ukupno)}</strong></p>

          <h2>Najzauzetija parkirališta</h2>
          <div className="tablica-okvir">
            <table className="tablica siroka">
              <thead>
                <tr><th>Parkiralište</th><th>Parkiranja</th><th>Sati</th><th>Prosj. trajanje</th><th>Rezervacije</th><th>Iskorištenost</th></tr>
              </thead>
              <tbody>
                {s.zauzetost.map((z) => (
                  <tr key={z.parkiraliste.id}>
                    <th scope="row">{z.parkiraliste.naziv}</th>
                    <td>{z.broj_parkiranja}<Stupac vrijednost={z.broj_parkiranja} najvise={najviseParkiranja} /></td>
                    <td>{z.ukupno_sati}</td><td>{z.prosjecno_trajanje_min} min</td>
                    <td>{z.broj_rezervacija}</td><td>{z.iskoristenost_posto} %</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <h2>Prihodi</h2>
          {s.prihodi.po_parkiralistima.length === 0 ? <p>U razdoblju nema prihoda.</p> : (
            <div className="tablica-okvir">
              <table className="tablica siroka">
                <thead><tr><th>Parkiralište</th><th>Prihod</th></tr></thead>
                <tbody>
                  {s.prihodi.po_parkiralistima.map((p) => (
                    <tr key={p.parkiraliste.id}><th scope="row">{p.parkiraliste.naziv}</th><td>{novac(p.iznos)}</td></tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          {s.prihodi.razdoblja.length > 0 && (
            <details>
              <summary>Prihod po danima ({s.prihodi.razdoblja.length})</summary>
              <table className="tablica">
                <thead><tr><th>Dan</th><th>Parkiranja</th><th>Iznos</th></tr></thead>
                <tbody>
                  {s.prihodi.razdoblja.map((r) => (
                    <tr key={r.razdoblje}><td>{r.razdoblje}</td><td>{r.broj_parkiranja}</td><td>{novac(r.iznos)}</td></tr>
                  ))}
                </tbody>
              </table>
            </details>
          )}

          <h2>Vršna razdoblja</h2>
          {s.potraznja.najveca_potraznja === null ? <p>U razdoblju nema ulazaka ni rezervacija.</p> : (
            <>
              <p>Najveća potražnja: <strong>{s.potraznja.najveca_potraznja.dan}</strong>,{' '}
                <strong>{s.potraznja.najveca_potraznja.sat}:00</strong>.</p>
              <div className="tablica-okvir">
                <table className="tablica siroka">
                  <thead><tr><th>Sat</th><th>Ulasci</th><th>Rezervacije</th></tr></thead>
                  <tbody>
                    {satiSUlascima.map((x) => (
                      <tr key={x.sat}>
                        <th scope="row">{x.sat}:00</th>
                        <td>{x.ulasci}<Stupac vrijednost={x.ulasci} najvise={najviseUlazaka} /></td>
                        <td>{x.rezervacije}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <div className="tablica-okvir">
                <table className="tablica siroka">
                  <thead><tr><th>Dan u tjednu</th><th>Ulasci</th><th>Rezervacije</th></tr></thead>
                  <tbody>
                    {s.potraznja.po_danima.map((d) => (
                      <tr key={d.dan}>
                        <th scope="row">{d.naziv}</th>
                        <td>{d.ulasci}<Stupac vrijednost={d.ulasci} najvise={najviseDan} /></td>
                        <td>{d.rezervacije}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </>
          )}
        </>
      )}
    </>
  )
}

export default Statistika
