import { Link, useLocation, useNavigate } from 'react-router-dom'
import Polje from '../components/Polje'
import { prijavi } from '../api/auth'
import { useKorisnik } from '../utils/korisnik'
import { useObrazac } from '../utils/useObrazac'
import { provjeriPrijavu } from '../utils/validacija'

function Prijava() {
  const { postaviKorisnika } = useKorisnik()
  const navigiraj = useNavigate()
  const povratak = (useLocation().state as { povratak?: string } | null)?.povratak ?? '/'
  const { vrijednosti, greske, poruka, salje, promjena, posalji } = useObrazac(
    { email: '', lozinka: '' },
    provjeriPrijavu,
    async ({ email, lozinka }) => {
      postaviKorisnika(await prijavi(email, lozinka))
      navigiraj(povratak, { replace: true })
      return ''
    },
  )

  return (
    <div className="obrazac">
      <h1>Prijava</h1>
      <form onSubmit={posalji} noValidate>
        <Polje id="email" oznaka="E-mail" type="email" autoComplete="email" maxLength={190}
          value={vrijednosti.email} onChange={promjena} greska={greske.email} />
        <Polje id="lozinka" oznaka="Lozinka" type="password" autoComplete="current-password"
          value={vrijednosti.lozinka} onChange={promjena} greska={greske.lozinka} />
        <button type="submit" className="gumb" disabled={salje}>Prijavi se</button>
      </form>
      <p role="status">{poruka}</p>
      <p>Nemate račun? <Link to="/registracija">Registrirajte se</Link></p>
    </div>
  )
}

export default Prijava
