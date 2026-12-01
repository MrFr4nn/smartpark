import { useEffect, useRef } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import type { Parkiraliste } from '../api/parkiralista'

function Karta({ parkiralista }: { parkiralista: Parkiraliste[] }) {
  const element = useRef<HTMLDivElement>(null)

  useEffect(() => {
    if (!element.current) return

    const karta = L.map(element.current).setView([45.65, 16.15], 9)

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(karta)

    const tocke: L.LatLngTuple[] = []
    for (const p of parkiralista) {
      if (p.geografska_sirina === null || p.geografska_duzina === null) continue
      const tocka: L.LatLngTuple = [p.geografska_sirina, p.geografska_duzina]
      tocke.push(tocka)

      // textContent umjesto HTML stringa: zastita od XSS-a
      const opis = document.createElement('div')
      opis.textContent = `${p.naziv}, ${p.adresa}`

      L.circleMarker(tocka, { radius: 9, color: '#1f4e79', fillOpacity: 0.8 })
        .bindPopup(opis)
        .addTo(karta)
    }

    if (tocke.length > 0) {
      karta.fitBounds(L.latLngBounds(tocke), { padding: [30, 30], maxZoom: 15 })
    }

    // ciscenje kad se komponenta ukloni ili se podaci promijene
    return () => {
      karta.remove()
    }
  }, [parkiralista])

  return <div ref={element} className="karta" role="region" aria-label="Karta parkirališta" />
}

export default Karta
