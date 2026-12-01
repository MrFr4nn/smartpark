export function formatirajDatum(iso: string): string {
  return new Date(iso).toLocaleDateString('hr-HR')
}
