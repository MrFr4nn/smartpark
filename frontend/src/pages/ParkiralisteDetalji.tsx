import { useCallback, useMemo } from 'react'
import { Link, useParams } from 'react-router-dom'
import Karta from '../components/Karta'
import { dohvatiParkiraliste, dohvatiPrognozu } from '../api/parkiralista'
import { useDohvat } from '../utils/useDohvat'

const euro = new Intl.NumberFormat('hr-HR', { style: 'currency', currency: 'EUR' })

// Open-Meteo preko vlastitog API-ja; uz spremljene podatke prikazuje se vrijeme zadnjeg dohvata
function Prognoza({ id }: { id: number }) {
  const dohvat = useCallback(() => dohvatiPrognozu(id), [id])
  const { podaci: v, greska, ucitavanje } = useDohvat(dohvat)

  if (ucitavanje) return <p role="status">Učitavanje prognoze…</p>
  if (greska || !v) return <p className="greska">Vremenska prognoza trenutno nije dostupna.</p>

  const dohvaceno = new Date(v.dohvaceno).toLocaleString('hr-HR', { dateStyle: 'short', timeStyle: 'short' })
  return (
    <>
      <p>
        {v.trenutno.opis}, {v.trenutno.temperatura} °C, oborine {v.trenutno.oborine} mm, vjetar {v.trenutno.vjetar} km/h
      </p>
      <p className="meta">
        {v.zastarjelo ? 'Servis trenutno nije dostupan, prikazani su zadnji spremljeni podaci. ' : ''}
        Podaci dohvaćeni: {dohvaceno}. Izvor: {v.izvor}
      </p>
    </>
  )
}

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
      <p>{p.adresa}, {p.grad}</p>

      <table className="tablica">
        <tbody>
          <tr><th scope="row">Radno vrijeme</th><td>{p.radi_od} – {p.radi_do}</td></tr>
          <tr><th scope="row">Cijena po satu</th><td>{p.cijena_po_satu === null ? 'Nema cjenika' : euro.format(p.cijena_po_satu)}</td></tr>
          <tr>
            <th scope="row">Dnevni maksimum</th>
            <td>{p.dnevni_maksimum === null ? 'Nema' : euro.format(p.dnevni_maksimum)}</td>
          </tr>
          <tr><th scope="row">Ukupno mjesta</th><td>{p.broj_mjesta}</td></tr>
        </tbody>
      </table>

      <h2>Dostupnost</h2>
      <p>
        {p.otvoreno_sada ? 'Otvoreno' : 'Trenutno zatvoreno'}. Slobodno mjesta sada:{' '}
        <strong>{p.slobodno_mjesta}</strong> od {p.broj_mjesta}.
      </p>

      <p><Link className="gumb" to={`/parkiralista/${p.id}/rezervacija`}>Rezerviraj mjesto</Link></p>

      <h2>Vremenska prognoza</h2>
      <Prognoza id={p.id} />

      <h2>Lokacija</h2>
      <Karta parkiralista={zaKartu} />
    </>
  )
}

export default ParkiralisteDetalji
