const euro = new Intl.NumberFormat('hr-HR', { style: 'currency', currency: 'EUR' })

export const novac = (iznos: number) => euro.format(iznos)
