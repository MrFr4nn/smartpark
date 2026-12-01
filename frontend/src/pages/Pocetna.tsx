import { Link } from 'react-router-dom'

function Pocetna() {
  return (
    <>
      <h1>Pronađite i rezervirajte parkirno mjesto</h1>
      <p>
        SmartPark prikazuje parkirališta, cijene i radno vrijeme te omogućuje
        rezervaciju mjesta i pregled troškova parkiranja.
      </p>
      <Link to="/parkiralista" className="gumb">Pregled parkirališta</Link>

      <div className="kartice">
        <section className="kartica">
          <h2>Pregled</h2>
          <p>Lokacije, cjenik, radno vrijeme i dostupnost mjesta.</p>
        </section>
        <section className="kartica">
          <h2>Rezervacija</h2>
          <p>Odabir parkirališta i vremenskog termina.</p>
        </section>
        <section className="kartica">
          <h2>Korisnički račun</h2>
          <p>Rezervacije, povijest parkiranja i troškovi.</p>
        </section>
      </div>
    </>
  )
}

export default Pocetna
