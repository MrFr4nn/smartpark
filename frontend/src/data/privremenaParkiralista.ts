import type { Parkiraliste } from '../api/parkiralista'

// PRIVREMENO: kopija testnih podataka iz seed.sql dok API nije dostupan
export const privremenaParkiralista: Parkiraliste[] = [
  { id: 1, naziv: 'Demo parkiralište Centar', adresa: 'Ilica 1', grad: 'Zagreb',
    geografska_sirina: 45.8131, geografska_duzina: 15.9747, radi_od: '00:00', radi_do: '24:00' },
  { id: 2, naziv: 'Demo parkiralište Kolodvor', adresa: 'Trg kralja Tomislava 12', grad: 'Zagreb',
    geografska_sirina: 45.8049, geografska_duzina: 15.9786, radi_od: '06:00', radi_do: '22:00' },
  { id: 3, naziv: 'Demo parkiralište Sisak', adresa: 'Rimska ulica 10', grad: 'Sisak',
    geografska_sirina: 45.485, geografska_duzina: 16.373, radi_od: '07:00', radi_do: '21:00' },
]
