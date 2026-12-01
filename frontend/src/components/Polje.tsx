import type { InputHTMLAttributes } from 'react'

type Props = InputHTMLAttributes<HTMLInputElement> & {
  id: string
  oznaka: string
  greska?: string
}

// jedno polje obrasca: oznaka, unos i poruka o gresci
function Polje({ id, oznaka, greska, ...unos }: Props) {
  return (
    <div className="polje">
      <label htmlFor={id}>{oznaka}</label>
      <input
        id={id}
        name={id}
        aria-invalid={greska ? true : undefined}
        aria-describedby={greska ? `${id}-greska` : undefined}
        {...unos}
      />
      {greska && (
        <p id={`${id}-greska`} className="greska">
          {greska}
        </p>
      )}
    </div>
  )
}

export default Polje
