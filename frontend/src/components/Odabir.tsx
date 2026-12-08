import type { SelectHTMLAttributes } from 'react'

type Props = SelectHTMLAttributes<HTMLSelectElement> & { id: string; oznaka: string; greska?: string }

function Odabir({ id, oznaka, greska, children, ...odabir }: Props) {
  return (
    <div className="polje">
      <label htmlFor={id}>{oznaka}</label>
      <select id={id} name={id} aria-invalid={greska ? true : undefined}
        aria-describedby={greska ? `${id}-greska` : undefined} {...odabir}>
        {children}
      </select>
      {greska && <p id={`${id}-greska`} className="greska">{greska}</p>}
    </div>
  )
}

export default Odabir
