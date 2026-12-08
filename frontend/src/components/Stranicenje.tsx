type Props = { stranica: number; ukupnoStranica: number; naPromjenu: (stranica: number) => void }

function Stranicenje({ stranica, ukupnoStranica, naPromjenu }: Props) {
  if (ukupnoStranica <= 1) return null
  return (
    <nav className="stranicenje gumbi" aria-label="Stranice">
      <button type="button" className="gumb" disabled={stranica <= 1} onClick={() => naPromjenu(stranica - 1)}>
        Prethodna
      </button>
      <span>Stranica {stranica} od {ukupnoStranica}</span>
      <button type="button" className="gumb" disabled={stranica >= ukupnoStranica}
        onClick={() => naPromjenu(stranica + 1)}>
        Sljedeća
      </button>
    </nav>
  )
}

export default Stranicenje
