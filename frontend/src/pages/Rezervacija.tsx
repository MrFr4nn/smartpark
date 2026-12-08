import { useCallback, useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useParams } from 'react-router-dom'
import { dohvatiParkiraliste } from '../api/parkiralista'
import { dohvatiDostupnost, stvoriRezervaciju } from '../api/rezervacije'
import Odabir from '../components/Odabir'
import Polje from '../components/Polje'
import Poruke from '../components/Poruke'
import Stanje from '../components/Stanje'
import { novac } from '../utils/format'
import { useDohvat } from '../utils/useDohvat'
import { useRadnja } from '../utils/useRadnja'
import { provjeriTermin, zaSate } from '../utils/vrijeme'

const NAZIVI_TIPOVA: Record<string, string> = { standardno: 'standardno', invalidsko: 'invalidsko', elektricno: 'električno' }

function Rezervacija() {
  const id = Number(useParams().id)
  const parkiraliste = useDohvat(useCallback(() => dohvatiParkiraliste(id), [id]))

  if (!parkiraliste.podaci) {
    if (parkiraliste.ucitavanje || parkiraliste.greska) {
      return <Stanje ucitavanje={parkiraliste.ucitavanje} greska={parkiraliste.greska} />
    }
    return (
      <>
        <h1>Parkiralište nije pronađeno</h1>
        <Link to="/parkiralista">Povratak na parkirališta</Link>
      </>
    )
  }
  return <Obrazac id={id} naziv={parkiraliste.podaci.naziv} radnoVrijeme={`${parkiraliste.podaci.radi_od} – ${parkiraliste.podaci.radi_do}`} />
}

function Obrazac({ id, naziv, radnoVrijeme }: { id: number; naziv: string; radnoVrijeme: string }) {
  const [pocetak, setPocetak] = useState(() => zaSate(1))
  const [kraj, setKraj] = useState(() => zaSate(3))
  const [tip, setTip] = useState('')
  const [odabrano, setOdabrano] = useState('')
  const [greskaMjesta, setGreskaMjesta] = useState('')
  const radnja = useRadnja()

  const greskaTermina = provjeriTermin(pocetak, kraj)
  const dohvat = useCallback(
    () => (greskaTermina ? Promise.resolve(null) : dohvatiDostupnost(id, pocetak, kraj, tip)),
    [id, pocetak, kraj, tip, greskaTermina],
  )
  const { podaci: dostupnost, ucitavanje, osvjezi } = useDohvat(dohvat)

  // odabir vrijedi samo dok je mjesto i dalje na popisu slobodnih
  const mjesta = dostupnost?.slobodna_mjesta ?? []
  const mjestoId = mjesta.some((m) => m.id === Number(odabrano)) ? odabrano : ''
  const izvanRadnogVremena = dostupnost && !dostupnost.unutar_radnog_vremena

  async function posalji(e: FormEvent) {
    e.preventDefault()
    if (greskaTermina) return
    if (!mjestoId) {
      setGreskaMjesta('Odaberite parkirno mjesto.')
      return
    }
    setGreskaMjesta('')
    if (await radnja.pokreni(
      () => stvoriRezervaciju({ parkiraliste_id: id, mjesto_id: Number(mjestoId), pocetak, kraj }),
      'Rezervacija je spremljena.',
    )) {
      setOdabrano('')
      osvjezi()
    }
  }

  return (
    <div className="obrazac">
      <Link to={`/parkiralista/${id}`}>← {naziv}</Link>
      <h1>Rezervacija mjesta</h1>
      <p>Radno vrijeme: {radnoVrijeme}</p>
      <form onSubmit={posalji} noValidate>
        <Polje id="pocetak" oznaka="Početak" type="datetime-local" value={pocetak}
          onChange={(e) => setPocetak(e.target.value)} greska={radnja.polja.pocetak} />
        <Polje id="kraj" oznaka="Kraj" type="datetime-local" value={kraj}
          onChange={(e) => setKraj(e.target.value)} greska={greskaTermina || radnja.polja.kraj} />
        <Odabir id="tip" oznaka="Tip mjesta" value={tip} onChange={(e) => setTip(e.target.value)}>
          <option value="">Svi tipovi</option>
          <option value="standardno">standardno</option>
          <option value="elektricno">električno</option>
          <option value="invalidsko">invalidsko</option>
        </Odabir>

        {izvanRadnogVremena && (
          <p className="neuspjeh">Termin je izvan radnog vremena parkirališta ({radnoVrijeme}).</p>
        )}
        <Odabir id="mjesto" oznaka="Slobodno mjesto" value={mjestoId} greska={greskaMjesta || radnja.polja.mjesto_id}
          onChange={(e) => setOdabrano(e.target.value)}>
          <option value="">Odaberite mjesto</option>
          {mjesta.map((m) => <option key={m.id} value={m.id}>{m.oznaka} ({NAZIVI_TIPOVA[m.tip] ?? m.tip})</option>)}
        </Odabir>
        {dostupnost && !izvanRadnogVremena && mjesta.length === 0 && !ucitavanje && (
          <p>Za odabrani termin nema slobodnih mjesta.</p>
        )}
        {dostupnost && !izvanRadnogVremena && (
          <p>Procijenjena cijena: <strong>{novac(dostupnost.procijenjena_cijena)}</strong>. Konačan iznos
            obračunava se prema stvarnom ulazu i izlazu.</p>
        )}
        <button type="submit" className="gumb" disabled={radnja.salje || greskaTermina !== ''}>Rezerviraj</button>
      </form>
      <Poruke radnja={radnja} />
      {radnja.uspjeh && <p><Link to="/racun">Pregled mojih rezervacija</Link></p>}
    </div>
  )
}

export default Rezervacija
