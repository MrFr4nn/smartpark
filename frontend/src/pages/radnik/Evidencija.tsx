import { useCallback, useState } from 'react'
import type { FormEvent } from 'react'
import { dohvatiParkiranja, evidentirajIzlaz, evidentirajUlaz } from '../../api/parkiranja'
import { dohvatiParkiralista } from '../../api/parkiralista'
import { dohvatiRezervacije } from '../../api/rezervacije'
import { api } from '../../api/klijent'
import Odabir from '../../components/Odabir'
import Polje from '../../components/Polje'
import Poruke from '../../components/Poruke'
import Stanje from '../../components/Stanje'
import { formatirajVrijeme } from '../../utils/datum'
import { novac } from '../../utils/format'
import { useDohvat } from '../../utils/useDohvat'
import { useRadnja } from '../../utils/useRadnja'

type Mjesto = { id: number; oznaka: string; tip: string; stanje: string }

async function dohvatiMjesta(parkiralisteId: number): Promise<Mjesto[]> {
  return (await api<Mjesto[]>('GET', `/parkiralista/${parkiralisteId}/mjesta`)).data
}

function Ulaz({ naUlazu }: { naUlazu: () => void }) {
  const [nacin, setNacin] = useState<'rezervacija' | 'bez'>('rezervacija')
  const [rezervacijaId, setRezervacijaId] = useState('')
  const [parkiralisteId, setParkiralisteId] = useState('')
  const [mjestoId, setMjestoId] = useState('')
  const [registracija, setRegistracija] = useState('')
  const [greske, setGreske] = useState<Record<string, string>>({})
  const radnja = useRadnja()

  const rezervacije = useDohvat(useCallback(() => dohvatiRezervacije({ status: 'aktivna', poStranici: 100 }), []))
  const parkiralista = useDohvat(dohvatiParkiralista)
  const mjesta = useDohvat(useCallback(
    () => (parkiralisteId ? dohvatiMjesta(Number(parkiralisteId)) : Promise.resolve([] as Mjesto[])), [parkiralisteId]))

  async function posalji(e: FormEvent) {
    e.preventDefault()
    const nove: Record<string, string> = {}
    // poslužitelj sam uklanja razmake i crtice i pretvara slova u velika
    const reg = registracija.replace(/[\s-]/g, '').toUpperCase()
    if (!/^[A-Z0-9ČĆŽŠĐ]{2,15}$/.test(reg)) nove.registracija = 'Upišite registraciju (2–15 slova i brojeva).'
    if (nacin === 'rezervacija' && !rezervacijaId) nove.rezervacija_id = 'Odaberite rezervaciju.'
    if (nacin === 'bez' && !mjestoId) nove.mjesto_id = 'Odaberite mjesto.'
    setGreske(nove)
    if (Object.keys(nove).length > 0) return

    const podaci = nacin === 'rezervacija'
      ? { rezervacija_id: Number(rezervacijaId), registracija: registracija.trim() }
      : { mjesto_id: Number(mjestoId), registracija: registracija.trim() }
    if (await radnja.pokreni(() => evidentirajUlaz(podaci), 'Ulaz vozila je evidentiran.')) {
      setRezervacijaId('')
      setMjestoId('')
      setRegistracija('')
      naUlazu()
      rezervacije.osvjezi()
      mjesta.osvjezi()
    }
  }

  const prikaz = { ...radnja.polja, ...greske }
  return (
    <section>
      <h2>Novi ulaz</h2>
      <form className="obrazac" onSubmit={posalji} noValidate>
        <Odabir id="nacin" oznaka="Način ulaza" value={nacin}
          onChange={(e) => setNacin(e.target.value as 'rezervacija' | 'bez')}>
          <option value="rezervacija">Vozilo s rezervacijom</option>
          <option value="bez">Vozilo bez rezervacije</option>
        </Odabir>

        {nacin === 'rezervacija' ? (
          <Odabir id="rezervacija_id" oznaka="Aktivna rezervacija" value={rezervacijaId} greska={prikaz.rezervacija_id}
            onChange={(e) => setRezervacijaId(e.target.value)}>
            <option value="">Odaberite rezervaciju</option>
            {rezervacije.podaci?.data.map((r) => (
              <option key={r.id} value={r.id}>
                #{r.id} {r.korisnik.ime} {r.korisnik.prezime}, {r.parkiraliste.naziv} {r.mjesto.oznaka}, {formatirajVrijeme(r.pocetak)}
              </option>
            ))}
          </Odabir>
        ) : (
          <>
            <Odabir id="parkiraliste" oznaka="Parkiralište" value={parkiralisteId}
              onChange={(e) => { setParkiralisteId(e.target.value); setMjestoId('') }}>
              <option value="">Odaberite parkiralište</option>
              {parkiralista.podaci?.map((p) => <option key={p.id} value={p.id}>{p.naziv}</option>)}
            </Odabir>
            <Odabir id="mjesto_id" oznaka="Slobodno mjesto" value={mjestoId} greska={prikaz.mjesto_id}
              onChange={(e) => setMjestoId(e.target.value)}>
              <option value="">Odaberite mjesto</option>
              {mjesta.podaci?.filter((m) => m.stanje === 'slobodno').map((m) => (
                <option key={m.id} value={m.id}>{m.oznaka} ({m.tip})</option>
              ))}
            </Odabir>
          </>
        )}

        <Polje id="registracija" oznaka="Registracija vozila" maxLength={15} value={registracija}
          onChange={(e) => setRegistracija(e.target.value)} greska={prikaz.registracija} />
        <button type="submit" className="gumb" disabled={radnja.salje}>Evidentiraj ulaz</button>
      </form>
      <Poruke radnja={radnja} />
    </section>
  )
}

function Evidencija() {
  const dohvat = useCallback(() => dohvatiParkiranja({ stanje: 'aktivno', poStranici: 100 }), [])
  const { podaci, greska, ucitavanje, osvjezi } = useDohvat(dohvat)
  const radnja = useRadnja()
  const [racun, setRacun] = useState('')

  async function izlaz(id: number, registracija: string) {
    if (!window.confirm(`Evidentirati izlaz vozila ${registracija}?`)) return
    setRacun('')
    let iznos = 0
    if (await radnja.pokreni(async () => { iznos = (await evidentirajIzlaz(id)).iznos ?? 0 }, '')) {
      setRacun(`Vozilo ${registracija} je izašlo. Za naplatu: ${novac(iznos)}.`)
      osvjezi()
    }
  }

  return (
    <>
      <h1>Ulaz i izlaz vozila</h1>
      <Ulaz naUlazu={osvjezi} />

      <h2>Vozila na parkiralištima</h2>
      <Poruke radnja={radnja} />
      <div role="status">{racun && <p className="uspjeh">{racun}</p>}</div>
      <Stanje ucitavanje={ucitavanje} greska={greska} />
      {podaci && podaci.data.length === 0 && <p>Trenutno nema vozila na parkiralištima.</p>}
      {podaci && podaci.data.length > 0 && (
        <div className="tablica-okvir">
          <table className="tablica">
            <thead>
              <tr><th>Registracija</th><th>Parkiralište</th><th>Mjesto</th><th>Ulaz</th><th>Do sada</th><th>Radnja</th></tr>
            </thead>
            <tbody>
              {podaci.data.map((p) => (
                <tr key={p.id}>
                  <td>{p.registracija}</td><td>{p.parkiraliste.naziv}</td><td>{p.mjesto.oznaka}</td>
                  <td>{formatirajVrijeme(p.ulaz)}</td>
                  <td>{p.trenutni_iznos === null ? '—' : novac(p.trenutni_iznos)}</td>
                  <td>
                    <button type="button" className="gumb" disabled={radnja.salje}
                      onClick={() => izlaz(p.id, p.registracija)}>Evidentiraj izlaz</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </>
  )
}

export default Evidencija
