import { Route, Routes } from 'react-router-dom'
import Layout from './components/Layout'
import Pocetna from './pages/Pocetna'
import OProjektu from './pages/OProjektu'
import UIzradi from './pages/UIzradi'
import Parkiralista from './pages/Parkiralista'
import Prijava from './pages/Prijava'
import Registracija from './pages/Registracija'

function App() {
  return (
    <Routes>
      <Route element={<Layout />}>
        <Route path="/" element={<Pocetna />} />
        <Route path="/parkiralista" element={<Parkiralista />} />
        <Route path="/obavijesti" element={<UIzradi naslov="Obavijesti" />} />
        <Route path="/o-projektu" element={<OProjektu />} />
        <Route path="/prijava" element={<Prijava />} />
        <Route path="/registracija" element={<Registracija />} />
        <Route path="*" element={<UIzradi naslov="Stranica nije pronađena" poruka="Provjerite adresu." />} />
      </Route>
    </Routes>
  )
}

export default App
