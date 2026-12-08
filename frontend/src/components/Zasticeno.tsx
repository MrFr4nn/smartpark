import { Link, Navigate, Outlet, useLocation } from 'react-router-dom'
import type { Korisnik } from '../api/auth'
import { useKorisnik } from '../utils/korisnik'

type Props = { uloge?: Korisnik['uloga'][] }

// Samo radi preglednosti sucelja. PRAVU ZASTITU provodi posluzitelj za svaki API poziv.
function Zasticeno({ uloge }: Props) {
  const { korisnik, provjereno } = useKorisnik()
  const lokacija = useLocation()

  if (!provjereno) return <p role="status">Učitavanje…</p>
  if (!korisnik) return <Navigate to="/prijava" replace state={{ povratak: lokacija.pathname }} />
  if (uloge && !uloge.includes(korisnik.uloga)) {
    return (
      <>
        <h1>Nemate ovlasti</h1>
        <p>Ova stranica nije dostupna vašoj ulozi.</p>
        <Link to="/">Povratak na početnu</Link>
      </>
    )
  }
  return <Outlet />
}

export default Zasticeno
