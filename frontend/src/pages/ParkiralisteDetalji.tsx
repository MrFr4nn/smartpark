import { useCallback, useMemo } from 'react'
import { Link, useParams } from 'react-router-dom'
import Karta from '../components/Karta'
import { dohvatiParkiraliste } from '../api/parkiralista'
import { useDohvat } from '../utils/useDohvat'

const euro = new Intl.NumberFormat('hr-HR', { style: 'currency', currency: 'EUR' })

function ParkiralisteDetalji() {
  const { id } = useParams()
  const dohvat = useCallback(() => dohvatiParkiraliste(Number(id)), [id])
  const { podaci: p, greska, ucitavanje } = useDohvat(dohvat)
  const zaKartu = useMemo(() => (p ? [p] : []), [p])

  if (ucitavanje) return <p role="status">Učitavanje…</p>
  if (greska) return <p role="alert" className="greska">Parkiralište trenutno nije moguće dohvatiti.</p>
  if (!p) {
    return (
      <>
        <h1>Parkiralište nije pronađeno</h1>
        <Link to="/parkiralista">Povratak na parkirališta</Link>
      </>
    )
  }

  return (
    <>
      <Link to="/parkiralista">← Sva parkirališta</Link>
      <h1>{p.naziv}</h1>
      <p className="napomena">Prikazani su privremeni demonstracijski podaci.</p>
      <p>{p.adresa}, {p.grad}</p>

      <table className="tablica">
        <tbody>
          <tr><th scope="row">Radno vrijeme</th><td>{p.radi_od} – {p.radi_do}</td></tr>
          <tr><th scope="row">Cijena po satu</th><td>{euro.format(p.cijena_po_satu)}</td></tr>
          <tr>
            <th scope="row">Dnevni maksimum</th>
            <td>{p.dnevni_maksimum === null ? 'Nema' : euro.format(p.dnevni_maksimum)}</td>
          </tr>
          <tr><th scope="row">Ukupno mjesta</th><td>{p.broj_mjesta}</td></tr>
        </tbody>
      </table>

      <h2>Dostupnost</h2>
      <p>Broj slobodnih mjesta bit će prikazan nakon povezivanja s poslužiteljem.</p>

      <h2>Vremenska prognoza</h2>
      <p>Prognoza će biti prikazana nakon povezivanja s poslužiteljem.</p>

      <h2>Lokacija</h2>
      <Karta parkiralista={zaKartu} />
    </>
  )
}

export default ParkiralisteDetalji
