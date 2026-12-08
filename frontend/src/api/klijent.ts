// Zajednicki poziv vlastitog API-ja (docs/api.md).
// Vite proxy salje /api na backend, pa kolacic sesije radi bez CORS-a.

const PREFIKS = '/api/v1'

export class ApiGreska extends Error {
  status: number
  kod: string
  polja: Record<string, string>

  constructor(status: number, kod: string, poruka: string, polja: Record<string, string> = {}) {
    super(poruka)
    this.status = status
    this.kod = kod
    this.polja = polja
  }
}

let csrfToken: string | null = null

export function postaviCsrfToken(token: string | null) {
  csrfToken = token
}

async function dohvatiCsrfToken(): Promise<string> {
  if (csrfToken === null) {
    const odgovor = await api<{ csrf_token: string }>('GET', '/auth/csrf')
    csrfToken = odgovor.data.csrf_token
  }
  return csrfToken
}

// vraca cijelo tijelo odgovora ({ data, meta }), za 204 vraca null
export async function api<T>(
  metoda: string,
  putanja: string,
  tijelo?: unknown,
): Promise<{ data: T; meta?: Record<string, number> }> {
  const zaglavlja: Record<string, string> = { Accept: 'application/json' }
  if (metoda !== 'GET') {
    zaglavlja['X-CSRF-Token'] = await dohvatiCsrfToken()
  }
  // FormData (upload slike): preglednik sam postavlja Content-Type s granicom
  const jeForma = tijelo instanceof FormData
  if (tijelo !== undefined && !jeForma) {
    zaglavlja['Content-Type'] = 'application/json'
  }

  const odgovor = await fetch(PREFIKS + putanja, {
    method: metoda,
    headers: zaglavlja,
    body: tijelo === undefined ? undefined : jeForma ? tijelo : JSON.stringify(tijelo),
    credentials: 'same-origin',
  })

  if (odgovor.status === 204) {
    return { data: null as T }
  }

  const json = await odgovor.json().catch(() => null)
  if (!odgovor.ok) {
    const g = json?.greska
    if (g?.kod === 'CSRF') csrfToken = null // token je istekao, sljedeci zahtjev dohvaca novi
    throw new ApiGreska(
      odgovor.status,
      g?.kod ?? 'GRESKA',
      g?.poruka ?? 'Poslužitelj trenutno nije dostupan. Pokušajte kasnije.',
      g?.polja ?? {},
    )
  }
  return json
}

// za detalje: nepostojeci zapis (404) nije greska, nego null
export async function dohvatiIliNull<T>(putanja: string): Promise<T | null> {
  try {
    return (await api<T>('GET', putanja)).data
  } catch (e) {
    if (e instanceof ApiGreska && e.status === 404) return null
    throw e
  }
}

export function porukaGreske(greska: unknown): string {
  return greska instanceof ApiGreska ? greska.message : 'Poslužitelj trenutno nije dostupan. Pokušajte kasnije.'
}
