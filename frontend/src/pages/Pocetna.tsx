import { Link } from 'react-router-dom'
import KarticaObavijesti from '../components/KarticaObavijesti'
import { dohvatiObavijesti } from '../api/obavijesti'
import { useDohvat } from '../utils/useDohvat'

// izdvojeni sadrzaj: tri najnovije obavijesti
async function dohvatiNajnovije() {
  const rezultat = await dohvatiObavijesti({ pretraga: '', kategorijaId: null, stranica: 1 })
  return rezultat.data.slice(0, 3)
}

function Pocetna() {
  const { podaci: najnovije, greska, ucitavanje } = useDohvat(dohvatiNajnovije)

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

      <h2>Najnovije obavijesti</h2>
      <p className="napomena">Privremeni demonstracijski podaci.</p>
      {ucitavanje && <p role="status">Učitavanje…</p>}
      {greska && <p role="alert" className="greska">Obavijesti trenutno nisu dostupne.</p>}
      {!ucitavanje && najnovije?.length === 0 && <p>Trenutno nema obavijesti.</p>}
      <div className="kartice">
        {najnovije?.map((o) => <KarticaObavijesti key={o.id} obavijest={o} />)}
      </div>
    </>
  )
}

export default Pocetna
