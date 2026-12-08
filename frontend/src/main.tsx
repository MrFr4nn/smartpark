import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import App from './App'
import { KorisnikProvider } from './utils/korisnik'
import './index.css'

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <BrowserRouter>
      <KorisnikProvider>
        <App />
      </KorisnikProvider>
    </BrowserRouter>
  </StrictMode>,
)
