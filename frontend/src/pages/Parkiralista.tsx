import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import Karta from '../components/Karta'
import { dohvatiParkiralista } from '../api/parkiralista'
import type { Parkiraliste } from '../api/parkiralista'

function ParkiralistaStranica() {
  const [svi, setSvi] = useState<Parkiraliste[]>([])
  const [ucitavanje, setUcitavanje] = useState(true)
  const [greska, setGreska] = useState('')
  const [pretraga, setPretraga] = useState('')
  const [grad, setGrad] = useState('')

  useEffect(() => {
    dohvatiParkiralista()
      .then(setSvi)
      .catch(() => setGreska('Parkirališta trenutno nije moguće dohvatiti. Pokušajte kasnije.'))
      .finally(() => setUcitavanje(false))
  }, [])

  const gradovi = [...new Set(svi.map((p) => p.grad))].sort()

  // useMemo: karta se ne crta ponovno ako se rezultat filtriranja nije mogao promijeniti
  const prikazana = useMemo(() => {
    const pojam = pretraga.trim().toLocaleLowerCase('hr')
    return svi.filter(
      (p) =>
        (grad === '' || p.grad === grad) &&
        `${p.naziv} ${p.adresa}`.toLocaleLowerCase('hr').includes(pojam),
    )
  }, [svi, pretraga, grad])

  if (ucitavanje) return <p role="status">Učitavanje…</p>
  if (greska) return <p role="alert" className="greska">{greska}</p>

  return (
    <>
      <h1>Parkirališta</h1>
      <p className="napomena">Prikazani su privremeni demonstracijski podaci. Sustav još nije povezan s bazom.</p>

      <div className="filtri">
        <div className="polje">
          <label htmlFor="pretraga">Pretraga po nazivu ili adresi</label>
          <input id="pretraga" type="search" value={pretraga}
            onChange={(e) => setPretraga(e.target.value)} />
        </div>
        <div className="polje">
          <label htmlFor="grad">Grad</label>
          <select id="grad" value={grad} onChange={(e) => setGrad(e.target.value)}>
            <option value="">Svi gradovi</option>
            {gradovi.map((g) => (
              <option key={g} value={g}>{g}</option>
            ))}
          </select>
        </div>
      </div>

      <p role="status">Pronađeno: {prikazana.length}</p>

      {prikazana.length === 0 ? (
        <p>Nema parkirališta za zadane uvjete. Promijenite pretragu ili grad.</p>
      ) : (
        <>
          <Karta parkiralista={prikazana} />
          <div className="kartice">
            {prikazana.map((p) => (
              <article key={p.id} className="kartica">
                <h2><Link to={`/parkiralista/${p.id}`}>{p.naziv}</Link></h2>
                <p>{p.adresa}, {p.grad}</p>
                <p>Radno vrijeme: {p.radi_od} – {p.radi_do}</p>
              </article>
            ))}
          </div>
        </>
      )}
    </>
  )
}

export default ParkiralistaStranica
