import { Route, Routes } from 'react-router-dom'
import Layout from './components/Layout'
import Pocetna from './pages/Pocetna'
import OProjektu from './pages/OProjektu'
import UIzradi from './pages/UIzradi'

function App() {
  return (
    <Routes>
      <Route element={<Layout />}>
        <Route path="/" element={<Pocetna />} />
        <Route path="/parkiralista" element={<UIzradi naslov="Parkirališta" />} />
        <Route path="/obavijesti" element={<UIzradi naslov="Obavijesti" />} />
        <Route path="/o-projektu" element={<OProjektu />} />
        <Route path="/prijava" element={<UIzradi naslov="Prijava" />} />
        <Route path="/registracija" element={<UIzradi naslov="Registracija" />} />
        <Route path="*" element={<UIzradi naslov="Stranica nije pronađena" poruka="Provjerite adresu." />} />
      </Route>
    </Routes>
  )
}

export default App
