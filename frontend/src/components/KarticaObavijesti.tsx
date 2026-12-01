import { Link } from 'react-router-dom'
import type { Obavijest } from '../api/obavijesti'
import { formatirajDatum } from '../utils/datum'

function KarticaObavijesti({ obavijest }: { obavijest: Obavijest }) {
  return (
    <article className="kartica">
      <h3>
        <Link to={`/obavijesti/${obavijest.id}`}>{obavijest.naslov}</Link>
      </h3>
      <p className="meta">
        {obavijest.kategorija.naziv} · {obavijest.autor} · {formatirajDatum(obavijest.objavljeno)}
      </p>
      <p>{obavijest.sazetak}</p>
    </article>
  )
}

export default KarticaObavijesti
