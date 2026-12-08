import { Route, Routes } from 'react-router-dom'
import Layout from './components/Layout'
import Pocetna from './pages/Pocetna'
import OProjektu from './pages/OProjektu'
import UIzradi from './pages/UIzradi'
import Parkiralista from './pages/Parkiralista'
import Prijava from './pages/Prijava'
import Registracija from './pages/Registracija'
import Obavijesti from './pages/Obavijesti'
import ObavijestDetalji from './pages/ObavijestDetalji'
import ParkiralisteDetalji from './pages/ParkiralisteDetalji'
import Zasticeno from './components/Zasticeno'
import CmsObavijesti from './pages/cms/CmsObavijesti'
import CmsObavijestObrazac from './pages/cms/CmsObavijestObrazac'
import Kategorije from './pages/admin/Kategorije'
import Korisnici from './pages/admin/Korisnici'

function App() {
  return (
    <Routes>
      <Route element={<Layout />}>
        <Route path="/" element={<Pocetna />} />
        <Route path="/parkiralista" element={<Parkiralista />} />
        <Route path="/parkiralista/:id" element={<ParkiralisteDetalji />} />
        <Route path="/obavijesti" element={<Obavijesti />} />
        <Route path="/obavijesti/:id" element={<ObavijestDetalji />} />
        <Route path="/o-projektu" element={<OProjektu />} />
        <Route path="/prijava" element={<Prijava />} />
        <Route path="/registracija" element={<Registracija />} />

        <Route element={<Zasticeno uloge={['radnik', 'administrator']} />}>
          <Route path="/cms/obavijesti" element={<CmsObavijesti />} />
          <Route path="/cms/obavijesti/nova" element={<CmsObavijestObrazac />} />
          <Route path="/cms/obavijesti/:id" element={<CmsObavijestObrazac />} />
        </Route>

        <Route element={<Zasticeno uloge={['administrator']} />}>
          <Route path="/admin/kategorije" element={<Kategorije />} />
          <Route path="/admin/korisnici" element={<Korisnici />} />
        </Route>

        <Route path="*" element={<UIzradi naslov="Stranica nije pronađena" poruka="Provjerite adresu." />} />
      </Route>
    </Routes>
  )
}

export default App
