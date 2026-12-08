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

export async function api<T>(
  metoda: string,
  putanja: string,
  tijelo?: unknown,
): Promise<{ data: T; meta?: Record<string, number> }> {
  const zaglavlja: Record<string, string> = { Accept: 'application/json' }
  if (metoda !== 'GET') {
    zaglavlja['X-CSRF-Token'] = await dohvatiCsrfToken()
  }
  if (tijelo !== undefined) {
    zaglavlja['Content-Type'] = 'application/json'
  }

  const odgovor = await fetch(PREFIKS + putanja, {
    method: metoda,
    headers: zaglavlja,
    body: tijelo === undefined ? undefined : JSON.stringify(tijelo),
    credentials: 'same-origin',
  })

  if (odgovor.status === 204) {
    return { data: null as T }
  }

  const json = await odgovor.json().catch(() => null)
  if (!odgovor.ok) {
    const g = json?.greska
    if (g?.kod === 'CSRF') csrfToken = null 
    throw new ApiGreska(
      odgovor.status,
      g?.kod ?? 'GRESKA',
      g?.poruka ?? 'Poslužitelj trenutno nije dostupan. Pokušajte kasnije.',
      g?.polja ?? {},
    )
  }
  return json
}

export async function dohvatiIliNull<T>(putanja: string): Promise<T | null> {
  try {
    return (await api<T>('GET', putanja)).data
  } catch (e) {
    if (e instanceof ApiGreska && e.status === 404) return null
    throw e
  }
}
