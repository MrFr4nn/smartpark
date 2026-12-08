import { useCallback, useEffect, useState } from 'react'
import type { ChangeEvent, FormEvent } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import {
  dohvatiCmsObavijest, izmijeniObavijest, postaviSliku, stvoriObavijest, ukloniSliku,
} from '../../api/cms'
import type { CmsObavijest, StatusObavijesti } from '../../api/cms'
import { dohvatiKategorije } from '../../api/obavijesti'
import type { Kategorija } from '../../api/obavijesti'
import { dohvatiParkiralista } from '../../api/parkiralista'
import type { Parkiraliste } from '../../api/parkiralista'
import Odabir from '../../components/Odabir'
import Polje from '../../components/Polje'
import Poruke from '../../components/Poruke'
import Stanje from '../../components/Stanje'
import Urednik from '../../components/Urednik'
import { useDohvat } from '../../utils/useDohvat'
import { useRadnja } from '../../utils/useRadnja'

const VRSTE_SLIKA = ['image/jpeg', 'image/png', 'image/webp']
const NAJVECA_SLIKA = 2 * 1024 * 1024

type Podaci = { kategorije: Kategorija[]; parkiralista: Parkiraliste[]; obavijest: CmsObavijest | null }

function CmsObavijestObrazac() {
  const id = useParams().id
  const broj = id ? Number(id) : null
  const dohvat = useCallback(async (): Promise<Podaci> => {
    const [kategorije, parkiralista, obavijest] = await Promise.all([
      dohvatiKategorije(),
      dohvatiParkiralista(),
      broj === null ? Promise.resolve(null) : dohvatiCmsObavijest(broj),
    ])
    return { kategorije, parkiralista, obavijest }
  }, [broj])
  const { podaci, greska, ucitavanje } = useDohvat(dohvat)

  if (!podaci) return <Stanje ucitavanje={ucitavanje} greska={greska} />
  // key: obrazac se puni iznova kad se promijeni obavijest
  return <Obrazac key={broj ?? 'nova'} {...podaci} />
}

function Obrazac({ kategorije, parkiralista, obavijest }: Podaci) {
  const navigiraj = useNavigate()
  const [naslov, setNaslov] = useState(obavijest?.naslov ?? '')
  const [sazetak, setSazetak] = useState(obavijest?.sazetak ?? '')
  const [kategorija, setKategorija] = useState(String(obavijest?.kategorija_id ?? ''))
  const [parkiraliste, setParkiraliste] = useState(String(obavijest?.parkiraliste_id ?? ''))
  const [status, setStatus] = useState<StatusObavijesti>(obavijest?.status ?? 'nacrt')
  const [sadrzaj, setSadrzaj] = useState(obavijest?.sadrzaj ?? '')
  const [slika, setSlika] = useState<File | null>(null)
  const [ukloniPostojecu, setUkloniPostojecu] = useState(false)
  const [pregled, setPregled] = useState<string | null>(null)
  const [greske, setGreske] = useState<Record<string, string>>({})
  const radnja = useRadnja()

  // oslobada privremenu adresu pregleda slike
  useEffect(() => () => {
    if (pregled) URL.revokeObjectURL(pregled)
  }, [pregled])

  function odabranaSlika(e: ChangeEvent<HTMLInputElement>) {
    const datoteka = e.target.files?.[0]
    if (!datoteka) return
    let poruka = ''
    if (!VRSTE_SLIKA.includes(datoteka.type)) poruka = 'Dopuštene su JPEG, PNG i WebP slike.'
    else if (datoteka.size > NAJVECA_SLIKA) poruka = 'Slika smije imati najviše 2 MB.'
    setGreske((g) => ({ ...g, slika: poruka }))
    if (poruka) {
      e.target.value = ''
      return
    }
    setSlika(datoteka)
    setPregled(URL.createObjectURL(datoteka))
    setUkloniPostojecu(false)
  }

  function ukloniSlikuKlik() {
    setSlika(null)
    setPregled(null)
    setUkloniPostojecu(true)
  }

  // slika koja se trenutno prikazuje
  const prikazana = pregled ?? (ukloniPostojecu ? null : (obavijest?.slika_url ?? null))
  // polja iz poslužitelja (npr. "naslov") vrijede uz ona iz preglednika
  const prikaz = { ...radnja.polja, ...greske }

  async function posalji(e: FormEvent) {
    e.preventDefault()
    const nove: Record<string, string> = {}
    if (naslov.trim().length < 3) nove.naslov = 'Naslov mora imati najmanje 3 znaka.'
    if (!sazetak.trim()) nove.sazetak = 'Upišite sažetak.'
    if (!kategorija) nove.kategorija_id = 'Odaberite kategoriju.'
    if (!sadrzaj) nove.sadrzaj = 'Upišite sadržaj.'
    if (greske.slika) nove.slika = greske.slika
    setGreske(nove)
    if (Object.keys(nove).length > 0) return

    const podaci = {
      naslov: naslov.trim(), sazetak: sazetak.trim(), sadrzaj,
      kategorija_id: Number(kategorija),
      parkiraliste_id: parkiraliste ? Number(parkiraliste) : null,
      status,
    }
    let spremljena = obavijest
    const uspjelo = await radnja.pokreni(async () => {
      spremljena = obavijest
        ? await izmijeniObavijest(obavijest.id, podaci)
        : await stvoriObavijest(podaci)
      if (slika) await postaviSliku(spremljena.id, slika)
      else if (ukloniPostojecu && obavijest?.slika_url) await ukloniSliku(spremljena.id)
    }, 'Obavijest je spremljena.')
    if (uspjelo && spremljena) navigiraj('/cms/obavijesti')
  }

  return (
    <>
      <Link to="/cms/obavijesti">← Popis za uređivanje</Link>
      <h1>{obavijest ? 'Uređivanje obavijesti' : 'Nova obavijest'}</h1>
      <form className="obrazac siroki" onSubmit={posalji} noValidate>
        <Polje id="naslov" oznaka="Naslov" maxLength={180} value={naslov}
          onChange={(e) => setNaslov(e.target.value)} greska={prikaz.naslov} />
        <Polje id="sazetak" oznaka="Sažetak" maxLength={500} value={sazetak}
          onChange={(e) => setSazetak(e.target.value)} greska={prikaz.sazetak} />
        <Odabir id="kategorija" oznaka="Kategorija" value={kategorija} greska={prikaz.kategorija_id}
          onChange={(e) => setKategorija(e.target.value)}>
          <option value="">Odaberite kategoriju</option>
          {kategorije.map((k) => <option key={k.id} value={k.id}>{k.naziv}</option>)}
        </Odabir>
        <Odabir id="parkiraliste" oznaka="Parkiralište (neobavezno)" value={parkiraliste}
          greska={prikaz.parkiraliste_id} onChange={(e) => setParkiraliste(e.target.value)}>
          <option value="">Bez parkirališta</option>
          {parkiralista.map((p) => <option key={p.id} value={p.id}>{p.naziv}</option>)}
        </Odabir>
        <Odabir id="status" oznaka="Status" value={status}
          onChange={(e) => setStatus(e.target.value as StatusObavijesti)}>
          <option value="nacrt">nacrt</option>
          <option value="objavljena">objavljena</option>
          {obavijest && <option value="povucena">povučena</option>}
        </Odabir>

        <Urednik pocetni={obavijest?.sadrzaj ?? ''} naPromjenu={setSadrzaj} greska={prikaz.sadrzaj} />

        {prikazana && (
          <div>
            <img className="slika pregled" src={prikazana} alt="Slika uz obavijest" />
            <p><button type="button" className="gumb opasno" onClick={ukloniSlikuKlik}>Ukloni sliku</button></p>
          </div>
        )}
        <Polje id="slika" key={prikazana ?? 'bez'} type="file" accept={VRSTE_SLIKA.join(',')}
          oznaka={prikazana ? 'Zamijeni sliku' : 'Slika (JPEG, PNG ili WebP, do 2 MB)'}
          onChange={odabranaSlika} greska={prikaz.slika} />

        <button type="submit" className="gumb" disabled={radnja.salje}>Spremi</button>
        <Poruke radnja={radnja} />
      </form>
    </>
  )
}

export default CmsObavijestObrazac
