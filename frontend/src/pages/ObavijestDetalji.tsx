import { useCallback } from 'react'
import { Link, useParams } from 'react-router-dom'
import DOMPurify from 'dompurify'
import { dohvatiObavijest } from '../api/obavijesti'
import { formatirajDatum } from '../utils/datum'
import { useDohvat } from '../utils/useDohvat'

function ObavijestDetalji() {
  const { id } = useParams()
  const dohvat = useCallback(() => dohvatiObavijest(Number(id)), [id])
  const { podaci: o, greska, ucitavanje } = useDohvat(dohvat)

  if (ucitavanje) return <p role="status">Učitavanje…</p>
  if (greska) return <p role="alert" className="greska">Obavijest trenutno nije moguće dohvatiti.</p>
  if (!o) {
    return (
      <>
        <h1>Obavijest nije pronađena</h1>
        <Link to="/obavijesti">Povratak na obavijesti</Link>
      </>
    )
  }

  return (
    <article>
      <Link to="/obavijesti">← Sve obavijesti</Link>
      <h1>{o.naslov}</h1>
      <p className="meta">
        {o.kategorija.naziv} · {o.autor} · {formatirajDatum(o.objavljeno)}
      </p>
      <p><strong>{o.sazetak}</strong></p>
      {o.slika_url && <img className="slika" src={o.slika_url} alt="" />}
      {/* HTML se cisti prije prikaza; posluzitelj ga takoder mora sanitizirati */}
      <div dangerouslySetInnerHTML={{ __html: DOMPurify.sanitize(o.sadrzaj) }} />
    </article>
  )
}

export default ObavijestDetalji
