// Vrijednost za <input type="datetime-local">: lokalno vrijeme "GGGG-MM-DDTHH:mm"
export function uTekst(datum: Date): string {
  const d = (n: number) => String(n).padStart(2, '0')
  return `${datum.getFullYear()}-${d(datum.getMonth() + 1)}-${d(datum.getDate())}T${d(datum.getHours())}:${d(datum.getMinutes())}`
}

export function zaSate(sati: number): string {
  return uTekst(new Date(Date.now() + sati * 3_600_000))
}

const MINUTA = 60_000

// Provjera termina prije slanja (pomaze korisniku). Poslužitelj provjerava sve ponovno,
// ukljucujuci radno vrijeme i preklapanja.
export function provjeriTermin(pocetak: string, kraj: string): string {
  if (!pocetak || !kraj) return 'Upišite početak i kraj.'
  const od = new Date(pocetak).getTime()
  const doKraja = new Date(kraj).getTime()
  if (od <= Date.now()) return 'Početak mora biti u budućnosti.'
  if (doKraja <= od) return 'Kraj mora biti nakon početka.'
  if (doKraja - od < 30 * MINUTA) return 'Rezervacija traje najmanje 30 minuta.'
  if (doKraja - od > 24 * 60 * MINUTA) return 'Rezervacija traje najviše 24 sata.'
  if (od > Date.now() + 30 * 24 * 60 * MINUTA) return 'Rezervirati se može najviše 30 dana unaprijed.'
  return ''
}
