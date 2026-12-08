import { useCallback, useState } from 'react'
import type { FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import {
  deaktivirajParkiraliste, dodajCjenik, dodajMjesto, dohvatiCjenike, dohvatiMjesta, dohvatiParkiralisteAdmin,
  stvoriParkiraliste, urediMjesto, urediParkiraliste,
} from '../../api/admin'
import type { ParkiralisteAdmin } from '../../api/admin'
import Odabir from '../../components/Odabir'
import Polje from '../../components/Polje'
import Poruke from '../../components/Poruke'
import Stanje from '../../components/Stanje'
import { formatirajVrijeme } from '../../utils/datum'
import { novac } from '../../utils/format'
import { useDohvat } from '../../utils/useDohvat'
import { useRadnja } from '../../utils/useRadnja'
import { broj, provjeriCjenik, provjeriParkiraliste } from '../../utils/validacija'
import { zaSate } from '../../utils/vrijeme'

type Greske = Record<string, string>

function Podaci({ parkiraliste, naSpremljeno }: { parkiraliste: ParkiralisteAdmin | null; naSpremljeno: () => void }) {
  const navigate = useNavigate()
  const [v, setV] = useState({
    naziv: parkiraliste?.naziv ?? '', adresa: parkiraliste?.adresa ?? '', grad: parkiraliste?.grad ?? '',
    geografska_sirina: String(parkiraliste?.geografska_sirina ?? ''),
    geografska_duzina: String(parkiraliste?.geografska_duzina ?? ''),
    radi_od: parkiraliste?.radi_od ?? '00:00', radi_do: parkiraliste?.radi_do ?? '24:00',
  })
  const [greske, setGreske] = useState<Greske>({})
  const radnja = useRadnja()
  const promjena = (e: { target: { name: string; value: string } }) => setV({ ...v, [e.target.name]: e.target.value })

  async function posalji(e: FormEvent) {
    e.preventDefault()
    const nove = provjeriParkiraliste(v)
    setGreske(nove)
    if (Object.keys(nove).length > 0) return
    const podaci = {
      naziv: v.naziv.trim(), adresa: v.adresa.trim(), grad: v.grad.trim(),
      geografska_sirina: broj(v.geografska_sirina), geografska_duzina: broj(v.geografska_duzina),
      radi_od: v.radi_od, radi_do: v.radi_do,
    }
    if (parkiraliste === null) {
      let novoId = 0
      if (await radnja.pokreni(async () => { novoId = (await stvoriParkiraliste(podaci)).id }, 'Parkiralište je stvoreno.')) {
        navigate(`/admin/parkiralista/${novoId}`)
      }
    } else if (await radnja.pokreni(() => urediParkiraliste(parkiraliste.id, podaci), 'Podaci su spremljeni.')) {
      naSpremljeno()
    }
  }

  async function promijeniStatus() {
    if (!parkiraliste) return
    if (parkiraliste.aktivno && !window.confirm('Deaktivirati parkiralište? Nestat će iz javnog prikaza.')) return
    const zadatak = () => (parkiraliste.aktivno ? deaktivirajParkiraliste(parkiraliste.id)
      : urediParkiraliste(parkiraliste.id, { aktivno: true }))
    // 409 PARKIRALISTE_U_UPORABI (vozila ili buduce rezervacije) prikaze se kao poruka
    if (await radnja.pokreni(zadatak, parkiraliste.aktivno ? 'Parkiralište je deaktivirano.' : 'Parkiralište je aktivirano.')) {
      naSpremljeno()
    }
  }

  const prikaz = { ...radnja.polja, ...greske }
  return (
    <section>
      <h2>{parkiraliste ? 'Podaci o parkiralištu' : 'Novo parkiralište'}</h2>
      <form className="obrazac" onSubmit={posalji} noValidate>
        <Polje id="naziv" oznaka="Naziv" maxLength={120} value={v.naziv} onChange={promjena} greska={prikaz.naziv} />
        <Polje id="adresa" oznaka="Adresa" maxLength={160} value={v.adresa} onChange={promjena} greska={prikaz.adresa} />
        <Polje id="grad" oznaka="Grad" maxLength={80} value={v.grad} onChange={promjena} greska={prikaz.grad} />
        <Polje id="geografska_sirina" oznaka="Geografska širina" inputMode="decimal" value={v.geografska_sirina}
          onChange={promjena} greska={prikaz.geografska_sirina} />
        <Polje id="geografska_duzina" oznaka="Geografska dužina" inputMode="decimal" value={v.geografska_duzina}
          onChange={promjena} greska={prikaz.geografska_duzina} />
        <Polje id="radi_od" oznaka="Radi od (HH:MM)" maxLength={5} value={v.radi_od} onChange={promjena} greska={prikaz.radi_od} />
        <Polje id="radi_do" oznaka="Radi do (HH:MM, 24:00 = cijeli dan)" maxLength={5} value={v.radi_do}
          onChange={promjena} greska={prikaz.radi_do} />
        <div className="gumbi">
          <button type="submit" className="gumb" disabled={radnja.salje}>Spremi</button>
          {parkiraliste && (
            <button type="button" className={parkiraliste.aktivno ? 'gumb opasno' : 'gumb'} disabled={radnja.salje}
              onClick={promijeniStatus}>{parkiraliste.aktivno ? 'Deaktiviraj' : 'Aktiviraj'}</button>
          )}
        </div>
      </form>
      <Poruke radnja={radnja} />
    </section>
  )
}

function Mjesta({ id }: { id: number }) {
  const { podaci, greska, ucitavanje, osvjezi } = useDohvat(useCallback(() => dohvatiMjesta(id), [id]))
  const [oznaka, setOznaka] = useState('')
  const [tip, setTip] = useState('standardno')
  const [greskaOznake, setGreskaOznake] = useState('')
  const radnja = useRadnja()

  async function dodaj(e: FormEvent) {
    e.preventDefault()
    if (!oznaka.trim() || oznaka.trim().length > 20) {
      setGreskaOznake('Oznaka ima 1 do 20 znakova.')
      return
    }
    setGreskaOznake('')
    if (await radnja.pokreni(() => dodajMjesto(id, oznaka.trim(), tip), 'Mjesto je dodano.')) {
      setOznaka('')
      osvjezi()
    }
  }

  async function prebaci(mjestoId: number, aktivno: boolean) {
    // 409 MJESTO_ZAUZETO ako je na mjestu vozilo ili ima buducu rezervaciju
    if (await radnja.pokreni(() => urediMjesto(mjestoId, { aktivno }), aktivno ? 'Mjesto je aktivirano.' : 'Mjesto je deaktivirano.')) {
      osvjezi()
    }
  }

  return (
    <section>
      <h2>Parkirna mjesta</h2>
      <form className="obrazac" onSubmit={dodaj} noValidate>
        <Polje id="oznaka" oznaka="Oznaka novog mjesta" maxLength={20} value={oznaka}
          onChange={(e) => setOznaka(e.target.value)} greska={greskaOznake || radnja.polja.oznaka} />
        <Odabir id="tip" oznaka="Tip" value={tip} onChange={(e) => setTip(e.target.value)} greska={radnja.polja.tip}>
          <option value="standardno">standardno</option>
          <option value="elektricno">električno</option>
          <option value="invalidsko">invalidsko</option>
        </Odabir>
        <button type="submit" className="gumb" disabled={radnja.salje}>Dodaj mjesto</button>
      </form>
      <Poruke radnja={radnja} />
      <Stanje ucitavanje={ucitavanje} greska={greska} />
      {podaci && podaci.length === 0 && <p>Parkiralište još nema mjesta.</p>}
      {podaci && podaci.length > 0 && (
        <div className="tablica-okvir">
          <table className="tablica">
            <thead><tr><th>Oznaka</th><th>Tip</th><th>Stanje</th><th>Radnja</th></tr></thead>
            <tbody>
              {podaci.map((m) => (
                <tr key={m.id}>
                  <td>{m.oznaka}</td><td>{m.tip}</td><td>{m.aktivno ? m.stanje : 'neaktivno'}</td>
                  <td>
                    <button type="button" className={m.aktivno ? 'gumb opasno' : 'gumb'} disabled={radnja.salje}
                      onClick={() => prebaci(m.id, !m.aktivno)}>{m.aktivno ? 'Deaktiviraj' : 'Aktiviraj'}</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  )
}

function Cjenici({ id, naPromjenu }: { id: number; naPromjenu: () => void }) {
  const { podaci, greska, ucitavanje, osvjezi } = useDohvat(useCallback(() => dohvatiCjenike(id), [id]))
  const [v, setV] = useState({ cijena_po_satu: '', dnevni_maksimum: '', vrijedi_od: zaSate(1) })
  const [greske, setGreske] = useState<Greske>({})
  const radnja = useRadnja()
  const promjena = (e: { target: { name: string; value: string } }) => setV({ ...v, [e.target.name]: e.target.value })

  async function posalji(e: FormEvent) {
    e.preventDefault()
    const nove = provjeriCjenik(v)
    setGreske(nove)
    if (Object.keys(nove).length > 0) return
    const podaci = {
      cijena_po_satu: broj(v.cijena_po_satu),
      dnevni_maksimum: v.dnevni_maksimum.trim() === '' ? null : broj(v.dnevni_maksimum),
      vrijedi_od: v.vrijedi_od,
    }
    if (await radnja.pokreni(() => dodajCjenik(id, podaci), 'Cjenik je dodan.')) {
      setV({ cijena_po_satu: '', dnevni_maksimum: '', vrijedi_od: zaSate(1) })
      osvjezi()
      naPromjenu()
    }
  }

  const prikaz = { ...radnja.polja, ...greske }
  return (
    <section>
      <h2>Cjenici</h2>
      <p>Novi cjenik zatvara dosadašnji otvoreni cjenik na svoj početak. Mora početi nakon početka postojećih cjenika.</p>
      <form className="obrazac" onSubmit={posalji} noValidate>
        <Polje id="cijena_po_satu" oznaka="Cijena po satu (€)" inputMode="decimal" value={v.cijena_po_satu}
          onChange={promjena} greska={prikaz.cijena_po_satu} />
        <Polje id="dnevni_maksimum" oznaka="Dnevni maksimum (€, prazno = bez maksimuma)" inputMode="decimal"
          value={v.dnevni_maksimum} onChange={promjena} greska={prikaz.dnevni_maksimum} />
        <Polje id="vrijedi_od" oznaka="Vrijedi od" type="datetime-local" value={v.vrijedi_od}
          onChange={promjena} greska={prikaz.vrijedi_od} />
        <button type="submit" className="gumb" disabled={radnja.salje}>Dodaj cjenik</button>
      </form>
      <Poruke radnja={radnja} />
      <Stanje ucitavanje={ucitavanje} greska={greska} />
      {podaci && podaci.length > 0 && (
        <div className="tablica-okvir">
          <table className="tablica">
            <thead><tr><th>Cijena / sat</th><th>Dnevni maksimum</th><th>Vrijedi od</th><th>Vrijedi do</th><th>Status</th></tr></thead>
            <tbody>
              {podaci.map((c) => (
                <tr key={c.id}>
                  <td>{novac(c.cijena_po_satu)}</td>
                  <td>{c.dnevni_maksimum === null ? '—' : novac(c.dnevni_maksimum)}</td>
                  <td>{formatirajVrijeme(c.vrijedi_od)}</td>
                  <td>{c.vrijedi_do ? formatirajVrijeme(c.vrijedi_do) : '—'}</td>
                  <td>{c.vazeci ? 'važeći' : ''}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  )
}

function ParkiralisteUredi() {
  const parametar = useParams().id
  const id = parametar ? Number(parametar) : null
  const dohvat = useCallback(() => (id === null ? Promise.resolve(null) : dohvatiParkiralisteAdmin(id)), [id])
  const { podaci, greska, ucitavanje, osvjezi } = useDohvat(dohvat)

  if (id !== null && !podaci) {
    return ucitavanje || greska ? <Stanje ucitavanje={ucitavanje} greska={greska} /> : (
      <>
        <h1>Parkiralište nije pronađeno</h1>
        <Link to="/admin/parkiralista">Povratak na popis</Link>
      </>
    )
  }
  return (
    <>
      <Link to="/admin/parkiralista">← Sva parkirališta</Link>
      <h1>{podaci ? podaci.naziv : 'Novo parkiralište'}</h1>
      {/* key: forma se ponovno inicijalizira kad se podaci osvjeze */}
      <Podaci key={podaci ? `${podaci.id}-${podaci.aktivno}` : 'novo'} parkiraliste={podaci} naSpremljeno={osvjezi} />
      {id !== null && <Mjesta id={id} />}
      {id !== null && <Cjenici id={id} naPromjenu={osvjezi} />}
    </>
  )
}

export default ParkiralisteUredi
