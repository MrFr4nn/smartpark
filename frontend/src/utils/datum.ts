export function formatirajDatum(iso: string): string {
  return new Date(iso).toLocaleDateString('hr-HR')
}

export function formatirajVrijeme(iso: string): string {
  return new Date(iso).toLocaleString('hr-HR', { dateStyle: 'short', timeStyle: 'short' })
}
