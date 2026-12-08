import { Link } from 'react-router-dom'
import Polje from '../components/Polje'
import { registriraj } from '../api/auth'
import { useObrazac } from '../utils/useObrazac'
import { provjeriRegistraciju } from '../utils/validacija'

function Registracija() {
  const { vrijednosti, greske, poruka, salje, promjena, posalji } = useObrazac(
    { ime: '', prezime: '', email: '', lozinka: '', potvrda: '' },
    provjeriRegistraciju,
    async ({ ime, prezime, email, lozinka }) => {
      await registriraj({ ime, prezime, email, lozinka })
      return 'Račun je otvoren. Sada se možete prijaviti.'
    },
  )

  return (
    <div className="obrazac">
      <h1>Registracija</h1>
      <p>Sva polja su obavezna.</p>
      <form onSubmit={posalji} noValidate>
        <Polje id="ime" oznaka="Ime" autoComplete="given-name" maxLength={60}
          value={vrijednosti.ime} onChange={promjena} greska={greske.ime} />
        <Polje id="prezime" oznaka="Prezime" autoComplete="family-name" maxLength={60}
          value={vrijednosti.prezime} onChange={promjena} greska={greske.prezime} />
        <Polje id="email" oznaka="E-mail" type="email" autoComplete="email" maxLength={190}
          value={vrijednosti.email} onChange={promjena} greska={greske.email} />
        <Polje id="lozinka" oznaka="Lozinka (najmanje 8 znakova)" type="password" autoComplete="new-password"
          value={vrijednosti.lozinka} onChange={promjena} greska={greske.lozinka} />
        <Polje id="potvrda" oznaka="Ponovite lozinku" type="password" autoComplete="new-password"
          value={vrijednosti.potvrda} onChange={promjena} greska={greske.potvrda} />
        <button type="submit" className="gumb" disabled={salje}>Registriraj se</button>
      </form>
      <p role="status">{poruka}</p>
      <p>Već imate račun? <Link to="/prijava">Prijavite se</Link></p>
    </div>
  )
}

export default Registracija
