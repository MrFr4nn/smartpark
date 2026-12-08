import { useCallback } from 'react'
import { dohvatiKorisnike, izmijeniKorisnika } from '../../api/korisnici'
import type { KorisnikAdmin } from '../../api/korisnici'
import Odabir from '../../components/Odabir'
import Poruke from '../../components/Poruke'
import Stanje from '../../components/Stanje'
import Stranicenje from '../../components/Stranicenje'
import { formatirajDatum } from '../../utils/datum'
import { useDohvat } from '../../utils/useDohvat'
import { useFiltri } from '../../utils/useFiltri'
import { useKorisnik } from '../../utils/korisnik'
import { useRadnja } from '../../utils/useRadnja'

function Korisnici() {
  const { korisnik: ja } = useKorisnik()
  const filtri = useFiltri()
  const pretraga = filtri.dohvati('q')
  const uloga = filtri.dohvati('uloga')
  const aktivan = filtri.dohvati('aktivan')
  const stranica = filtri.stranica

  const dohvat = useCallback(
    () => dohvatiKorisnike({ pretraga, uloga, aktivan, stranica }), [pretraga, uloga, aktivan, stranica])
  const { podaci, greska, ucitavanje, osvjezi } = useDohvat(dohvat)
  const radnja = useRadnja()

  async function izmijeni(k: KorisnikAdmin, izmjene: Parameters<typeof izmijeniKorisnika>[1], poruka: string) {
    if (await radnja.pokreni(() => izmijeniKorisnika(k.id, izmjene), poruka)) osvjezi()
  }

  return (
    <>
      <h1>Korisnici</h1>
      <p>Vlastiti račun ne možete deaktivirati ni mu promijeniti ulogu. Deaktivacija prekida i otvorene sesije korisnika.</p>

      <div className="filtri">
        <div className="polje">
          <label htmlFor="q">Pretraga (ime, prezime, e-mail)</label>
          <input id="q" type="search" value={pretraga} onChange={(e) => filtri.postavi('q', e.target.value)} />
        </div>
        <Odabir id="uloga" oznaka="Uloga" value={uloga} onChange={(e) => filtri.postavi('uloga', e.target.value)}>
          <option value="">Sve uloge</option>
          <option value="korisnik">korisnik</option>
          <option value="radnik">radnik</option>
          <option value="administrator">administrator</option>
        </Odabir>
        <Odabir id="aktivan" oznaka="Stanje" value={aktivan} onChange={(e) => filtri.postavi('aktivan', e.target.value)}>
          <option value="">Svi</option>
          <option value="1">aktivni</option>
          <option value="0">deaktivirani</option>
        </Odabir>
      </div>

      <Poruke radnja={radnja} />
      <Stanje ucitavanje={ucitavanje} greska={greska} />
      {podaci && podaci.data.length === 0 && <p>Nema korisnika za zadane uvjete.</p>}
      {podaci && podaci.data.length > 0 && (
        <>
          <p role="status">Ukupno: {podaci.meta.ukupno}</p>
          <div className="tablica-okvir">
            <table className="tablica">
              <thead>
                <tr><th>Ime i prezime</th><th>E-mail</th><th>Uloga</th><th>Stanje</th><th>Registriran</th><th>Radnja</th></tr>
              </thead>
              <tbody>
                {podaci.data.map((k) => {
                  const ja_sam = k.id === ja?.id
                  return (
                    <tr key={k.id}>
                      <td>{k.ime} {k.prezime}</td><td>{k.email}</td>
                      <td>
                        <select aria-label={`Uloga korisnika ${k.email}`} value={k.uloga}
                          disabled={ja_sam || radnja.salje}
                          onChange={(e) => {
                            const nova = e.target.value as KorisnikAdmin['uloga']
                            if (window.confirm(`Promijeniti ulogu korisnika ${k.email} u "${nova}"?`)) {
                              izmijeni(k, { uloga: nova }, 'Uloga je promijenjena.')
                            }
                          }}>
                          <option value="korisnik">korisnik</option>
                          <option value="radnik">radnik</option>
                          <option value="administrator">administrator</option>
                        </select>
                      </td>
                      <td>{k.aktivan ? 'aktivan' : 'deaktiviran'}</td>
                      <td>{formatirajDatum(k.stvoreno)}</td>
                      <td>
                        {!ja_sam && (
                          <button type="button" className={k.aktivan ? 'gumb opasno' : 'gumb'} disabled={radnja.salje}
                            onClick={() => {
                              if (k.aktivan && !window.confirm(`Deaktivirati korisnika ${k.email}?`)) return
                              izmijeni(k, { aktivan: !k.aktivan },
                                k.aktivan ? 'Korisnik je deaktiviran.' : 'Korisnik je aktiviran.')
                            }}>
                            {k.aktivan ? 'Deaktiviraj' : 'Aktiviraj'}
                          </button>
                        )}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </div>
          <Stranicenje stranica={podaci.meta.stranica} ukupnoStranica={podaci.meta.ukupno_stranica}
            naPromjenu={(s) => filtri.postavi('stranica', String(s))} />
        </>
      )}
    </>
  )
}

export default Korisnici
