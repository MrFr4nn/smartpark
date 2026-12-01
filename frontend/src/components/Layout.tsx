import { NavLink, Outlet } from 'react-router-dom'

function Layout() {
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
            <NavLink to="/prijava">Prijava</NavLink>
            <NavLink to="/registracija">Registracija</NavLink>
          </nav>
        </div>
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
