import { useCallback, useState } from 'react'
import type { FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { promijeniLozinku, promijeniProfil } from '../api/profil'
import { dohvatiParkiranja, dohvatiTroskove } from '../api/parkiranja'
import { dohvatiRezervacije, otkaziRezervaciju } from '../api/rezervacije'
import Polje from '../components/Polje'
import Poruke from '../components/Poruke'
import Stanje from '../components/Stanje'
import Stranicenje from '../components/Stranicenje'
import { formatirajVrijeme } from '../utils/datum'
import { novac } from '../utils/format'
import { useDohvat } from '../utils/useDohvat'
import { useKorisnik } from '../utils/korisnik'
import { useObrazac } from '../utils/useObrazac'
import { useRadnja } from '../utils/useRadnja'
import { provjeriNovuLozinku } from '../utils/validacija'

const NAZIVI_STATUSA = { aktivna: 'aktivna', otkazana: 'otkazana', iskoristena: 'iskorištena', istekla: 'istekla' }

function Profil() {
  const { korisnik, postaviKorisnika } = useKorisnik()
  const [ime, setIme] = useState(korisnik?.ime ?? '')
  const [prezime, setPrezime] = useState(korisnik?.prezime ?? '')
  const [greske, setGreske] = useState<Record<string, string>>({})
  const radnja = useRadnja()

  async function posalji(e: FormEvent) {
    e.preventDefault()
    const nove: Record<string, string> = {}
    if (!ime.trim()) nove.ime = 'Upišite ime.'
    if (!prezime.trim()) nove.prezime = 'Upišite prezime.'
    setGreske(nove)
    if (Object.keys(nove).length > 0) return
    await radnja.pokreni(async () => {
      postaviKorisnika(await promijeniProfil({ ime: ime.trim(), prezime: prezime.trim() }))
    }, 'Podaci su spremljeni.')
  }

  const prikaz = { ...radnja.polja, ...greske }
  return (
    <section>
      <h2>Moji podaci</h2>
      <p>E-mail: {korisnik?.email} · uloga: {korisnik?.uloga}</p>
      <form className="obrazac" onSubmit={posalji} noValidate>
        <Polje id="ime" oznaka="Ime" maxLength={60} value={ime} onChange={(e) => setIme(e.target.value)} greska={prikaz.ime} />
        <Polje id="prezime" oznaka="Prezime" maxLength={60} value={prezime}
          onChange={(e) => setPrezime(e.target.value)} greska={prikaz.prezime} />
        <button type="submit" className="gumb" disabled={radnja.salje}>Spremi podatke</button>
        <Poruke radnja={radnja} />
      </form>
    </section>
  )
}

function PromjenaLozinke() {
  const { vrijednosti, greske, poruka, salje, promjena, posalji } = useObrazac(
    { trenutna_lozinka: '', nova_lozinka: '', potvrda: '' },
    provjeriNovuLozinku,
    async ({ trenutna_lozinka, nova_lozinka }) => {
      await promijeniLozinku(trenutna_lozinka, nova_lozinka)
      return 'Lozinka je promijenjena.'
    },
  )
  return (
    <section>
      <h2>Promjena lozinke</h2>
      <form className="obrazac" onSubmit={posalji} noValidate>
        <Polje id="trenutna_lozinka" oznaka="Trenutna lozinka" type="password" autoComplete="current-password"
          value={vrijednosti.trenutna_lozinka} onChange={promjena} greska={greske.trenutna_lozinka} />
        <Polje id="nova_lozinka" oznaka="Nova lozinka (najmanje 8 znakova)" type="password" autoComplete="new-password"
          value={vrijednosti.nova_lozinka} onChange={promjena} greska={greske.nova_lozinka} />
        <Polje id="potvrda" oznaka="Ponovite novu lozinku" type="password" autoComplete="new-password"
          value={vrijednosti.potvrda} onChange={promjena} greska={greske.potvrda} />
        <button type="submit" className="gumb" disabled={salje}>Promijeni lozinku</button>
      </form>
      <p role="status">{poruka}</p>
    </section>
  )
}

function Rezervacije() {
  const [stranica, setStranica] = useState(1)
  const dohvat = useCallback(() => dohvatiRezervacije({ stranica }), [stranica])
  const { podaci, greska, ucitavanje, osvjezi } = useDohvat(dohvat)
  const radnja = useRadnja()

  async function otkazi(id: number) {
    if (!window.confirm('Otkazati rezervaciju?')) return
    if (await radnja.pokreni(() => otkaziRezervaciju(id), 'Rezervacija je otkazana.')) osvjezi()
  }

  return (
    <section>
      <h2>Moje rezervacije</h2>
      <Poruke radnja={radnja} />
      <Stanje ucitavanje={ucitavanje} greska={greska} />
      {podaci && podaci.data.length === 0 && (
        <p>Nemate rezervacija. <Link to="/parkiralista">Odaberite parkiralište.</Link></p>
      )}
      {podaci && podaci.data.length > 0 && (
        <>
          <div className="tablica-okvir">
            <table className="tablica">
              <thead>
                <tr><th>Parkiralište</th><th>Mjesto</th><th>Od</th><th>Do</th><th>Procjena</th><th>Status</th><th>Radnja</th></tr>
              </thead>
              <tbody>
                {podaci.data.map((r) => (
                  <tr key={r.id}>
                    <td>{r.parkiraliste.naziv}</td><td>{r.mjesto.oznaka}</td>
                    <td>{formatirajVrijeme(r.pocetak)}</td><td>{formatirajVrijeme(r.kraj)}</td>
                    <td>{novac(r.procijenjena_cijena)}</td><td>{NAZIVI_STATUSA[r.status]}</td>
                    <td>
                      {r.moze_se_otkazati && (
                        <button type="button" className="gumb opasno" disabled={radnja.salje}
                          onClick={() => otkazi(r.id)}>Otkaži</button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Stranicenje stranica={podaci.meta.stranica} ukupnoStranica={podaci.meta.ukupno_stranica}
            naPromjenu={setStranica} />
        </>
      )}
    </section>
  )
}

function Povijest() {
  const [stranica, setStranica] = useState(1)
  const dohvat = useCallback(() => dohvatiParkiranja({ stranica }), [stranica])
  const { podaci, greska, ucitavanje } = useDohvat(dohvat)
  const troskovi = useDohvat(dohvatiTroskove)

  return (
    <section>
      <h2>Povijest parkiranja i troškovi</h2>
      {troskovi.podaci && (
        <>
          <p><strong>Ukupni troškovi: {novac(troskovi.podaci.ukupno)}</strong> ({troskovi.podaci.broj_parkiranja} parkiranja)</p>
          {troskovi.podaci.po_mjesecima.length > 0 && (
            <table className="tablica">
              <thead><tr><th>Mjesec</th><th>Parkiranja</th><th>Iznos</th></tr></thead>
              <tbody>
                {troskovi.podaci.po_mjesecima.map((m) => (
                  <tr key={m.mjesec}><td>{m.mjesec}</td><td>{m.broj_parkiranja}</td><td>{novac(m.iznos)}</td></tr>
                ))}
              </tbody>
            </table>
          )}
        </>
      )}
      {troskovi.greska && <p className="neuspjeh">Troškove trenutno nije moguće dohvatiti.</p>}

      <Stanje ucitavanje={ucitavanje} greska={greska} />
      {podaci && podaci.data.length === 0 && <p>Još nema evidentiranih parkiranja.</p>}
      {podaci && podaci.data.length > 0 && (
        <>
          <div className="tablica-okvir">
            <table className="tablica">
              <thead>
                <tr><th>Parkiralište</th><th>Mjesto</th><th>Registracija</th><th>Ulaz</th><th>Izlaz</th><th>Iznos</th></tr>
              </thead>
              <tbody>
                {podaci.data.map((p) => (
                  <tr key={p.id}>
                    <td>{p.parkiraliste.naziv}</td><td>{p.mjesto.oznaka}</td><td>{p.registracija}</td>
                    <td>{formatirajVrijeme(p.ulaz)}</td>
                    <td>{p.izlaz ? formatirajVrijeme(p.izlaz) : 'U tijeku'}</td>
                    <td>
                      {p.iznos !== null ? novac(p.iznos)
                        : p.trenutni_iznos !== null ? `${novac(p.trenutni_iznos)} (do sada)` : '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Stranicenje stranica={podaci.meta.stranica} ukupnoStranica={podaci.meta.ukupno_stranica}
            naPromjenu={setStranica} />
        </>
      )}
    </section>
  )
}

function Racun() {
  return (
    <>
      <h1>Moj račun</h1>
      <Profil />
      <Rezervacije />
      <Povijest />
      <PromjenaLozinke />
    </>
  )
}

export default Racun
