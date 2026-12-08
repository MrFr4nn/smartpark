import { useState } from 'react'
import type { FormEvent } from 'react'
import {
  dohvatiKategorijeAdmin, obrisiKategoriju, preimenujKategoriju, stvoriKategoriju,
} from '../../api/kategorije'
import type { KategorijaAdmin } from '../../api/kategorije'
import Polje from '../../components/Polje'
import Poruke from '../../components/Poruke'
import Stanje from '../../components/Stanje'
import { useDohvat } from '../../utils/useDohvat'
import { useRadnja } from '../../utils/useRadnja'

function Kategorije() {
  const { podaci, greska, ucitavanje, osvjezi } = useDohvat(dohvatiKategorijeAdmin)
  const [naziv, setNaziv] = useState('')
  const [uredivana, setUredivana] = useState<number | null>(null)
  const [greskaNaziva, setGreskaNaziva] = useState('')
  const radnja = useRadnja()

  function ocisti() {
    setNaziv('')
    setUredivana(null)
    setGreskaNaziva('')
  }

  async function posalji(e: FormEvent) {
    e.preventDefault()
    if (naziv.trim().length < 2) {
      setGreskaNaziva('Naziv mora imati najmanje 2 znaka.')
      return
    }
    setGreskaNaziva('')
    const zadatak = () => (uredivana === null ? stvoriKategoriju(naziv.trim()) : preimenujKategoriju(uredivana, naziv.trim()))
    if (await radnja.pokreni(zadatak, 'Kategorija je spremljena.')) {
      ocisti()
      osvjezi()
    }
  }

  async function obrisi(k: KategorijaAdmin) {
    if (!window.confirm(`Obrisati kategoriju "${k.naziv}"?`)) return
    // ako kategorija ima obavijesti, poslužitelj vraća 409 i poruka se prikaže ispod
    if (await radnja.pokreni(() => obrisiKategoriju(k.id), 'Kategorija je obrisana.')) {
      ocisti()
      osvjezi()
    }
  }

  return (
    <>
      <h1>Kategorije obavijesti</h1>
      <p>Kategorija koja sadrži obavijesti (u bilo kojem statusu) ne može se obrisati.</p>
      <form className="obrazac" onSubmit={posalji} noValidate>
        <Polje id="naziv" oznaka={uredivana === null ? 'Nova kategorija' : 'Novi naziv kategorije'} maxLength={80}
          value={naziv} onChange={(e) => setNaziv(e.target.value)} greska={greskaNaziva || radnja.polja.naziv} />
        <div className="gumbi">
          <button type="submit" className="gumb" disabled={radnja.salje}>Spremi</button>
          {uredivana !== null && <button type="button" className="gumb" onClick={ocisti}>Odustani</button>}
        </div>
      </form>
      <Poruke radnja={radnja} />
      <Stanje ucitavanje={ucitavanje} greska={greska} />
      {podaci && (
        <div className="tablica-okvir">
          <table className="tablica">
            <thead><tr><th>Naziv</th><th>Obavijesti</th><th>Objavljenih</th><th>Radnje</th></tr></thead>
            <tbody>
              {podaci.map((k) => (
                <tr key={k.id}>
                  <td>{k.naziv}</td><td>{k.broj_obavijesti ?? '—'}</td><td>{k.broj_objavljenih}</td>
                  <td>
                    <div className="gumbi">
                      <button type="button" className="gumb"
                        onClick={() => { setUredivana(k.id); setNaziv(k.naziv); setGreskaNaziva('') }}>Preimenuj</button>
                      <button type="button" className="gumb opasno" disabled={radnja.salje}
                        onClick={() => obrisi(k)}>Obriši</button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </>
  )
}

export default Kategorije
