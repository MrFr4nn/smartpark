import { Link } from 'react-router-dom'
import { dohvatiSvaParkiralista } from '../../api/admin'
import Stanje from '../../components/Stanje'
import { novac } from '../../utils/format'
import { useDohvat } from '../../utils/useDohvat'

function Parkiralista() {
  const { podaci, greska, ucitavanje } = useDohvat(dohvatiSvaParkiralista)
  return (
    <>
      <h1>Upravljanje parkiralištima</h1>
      <p><Link className="gumb" to="/admin/parkiralista/novo">Novo parkiralište</Link></p>
      <Stanje ucitavanje={ucitavanje} greska={greska} />
      {podaci && (
        <div className="tablica-okvir">
          <table className="tablica">
            <thead>
              <tr><th>Naziv</th><th>Grad</th><th>Radno vrijeme</th><th>Mjesta</th><th>Cijena / sat</th><th>Status</th><th>Radnje</th></tr>
            </thead>
            <tbody>
              {podaci.map((p) => (
                <tr key={p.id}>
                  <td>{p.naziv}</td><td>{p.grad}</td><td>{p.radi_od} – {p.radi_do}</td>
                  <td>{p.broj_mjesta}</td>
                  <td>{p.cijena_po_satu === null ? 'nema cjenika' : novac(p.cijena_po_satu)}</td>
                  <td>{p.aktivno ? 'aktivno' : 'deaktivirano'}</td>
                  <td><Link className="gumb" to={`/admin/parkiralista/${p.id}`}>Uredi</Link></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </>
  )
}

export default Parkiralista
