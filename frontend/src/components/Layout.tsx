import { NavLink, Outlet, useNavigate } from 'react-router-dom'
import { odjavi } from '../api/auth'
import { useKorisnik } from '../utils/korisnik'

function Layout() {
  const { korisnik, postaviKorisnika } = useKorisnik()
  const navigiraj = useNavigate()

  async function odjava() {
    await odjavi().catch(() => {}) // i ako sesija vec istekla, korisnik je odjavljen
    postaviKorisnika(null)
    navigiraj('/')
  }

  return (
    <>
      <header className="zaglavlje">
        <div className="okvir zaglavlje-sadrzaj">
          <NavLink to="/" className="logo">SmartPark</NavLink>
          <nav aria-label="Glavna navigacija">
            <NavLink to="/" end>Početna</NavLink>
            <NavLink to="/parkiralista">Parkirališta</NavLink>
            <NavLink to="/obavijesti">Obavijesti</NavLink>
            <NavLink to="/o-projektu">O projektu</NavLink>
            {korisnik ? (
              <>
                <NavLink to="/racun">Moj račun</NavLink>
                <span>{korisnik.ime} ({korisnik.uloga})</span>
                <button type="button" className="gumb" onClick={odjava}>Odjava</button>
              </>
            ) : (
              <>
                <NavLink to="/prijava">Prijava</NavLink>
                <NavLink to="/registracija">Registracija</NavLink>
              </>
            )}
          </nav>
        </div>
        {(korisnik?.uloga === 'radnik' || korisnik?.uloga === 'administrator') && (
          <div className="okvir">
            <nav aria-label="Upravljanje" className="podizbornik">
              <NavLink to="/evidencija">Ulaz i izlaz</NavLink>
              <NavLink to="/cms/obavijesti">Uređivanje obavijesti</NavLink>
              {korisnik.uloga === 'administrator' && (
                <>
                  <NavLink to="/admin/kategorije">Kategorije</NavLink>
                  <NavLink to="/admin/korisnici">Korisnici</NavLink>
                  <NavLink to="/admin/parkiralista">Parkirališta</NavLink>
                  <NavLink to="/admin/rezervacije">Rezervacije</NavLink>
                  <NavLink to="/admin/statistika">Statistika</NavLink>
                  <NavLink to="/admin/dnevnik">Dnevnik</NavLink>
                </>
              )}
            </nav>
          </div>
        )}
      </header>

      <main className="okvir">
        <Outlet />
      </main>

      <footer className="podnozje">
        <div className="okvir">SmartPark – projekt na Tehničkom veleučilištu u Zagrebu</div>
      </footer>
    </>
  )
}

export default Layout
