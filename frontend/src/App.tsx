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
        <Route path="*" element={<UIzradi naslov="Stranica nije pronađena" poruka="Provjerite adresu." />} />
      </Route>
    </Routes>
  )
}

export default App
