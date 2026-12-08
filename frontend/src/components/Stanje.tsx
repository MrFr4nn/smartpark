// ucitavanje i greska pri dohvatu
function Stanje({ ucitavanje, greska }: { ucitavanje: boolean; greska: boolean }) {
  if (ucitavanje) return <p role="status">Učitavanje…</p>
  if (greska) return <p role="alert" className="neuspjeh">Podatke trenutno nije moguće dohvatiti.</p>
  return null
}

export default Stanje
