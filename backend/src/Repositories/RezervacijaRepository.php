<?php

declare(strict_types=1);

namespace SmartPark\Repositories;

use DateTimeImmutable;
use SmartPark\Core\Database;
use SmartPark\Core\Uvjeti;
use SmartPark\Core\Vrijeme;

final class RezervacijaRepository
{
    // cijena se uzima iz cjenika koji vrijedi na početku termina (za procjenu)
    private const SELECT = 'SELECT r.id, r.korisnik_id, r.mjesto_id, r.pocetak, r.kraj, r.status, r.stvoreno,
                                   k.ime AS korisnik_ime, k.prezime AS korisnik_prezime,
                                   m.oznaka AS mjesto_oznaka, m.tip AS mjesto_tip,
                                   p.id AS parkiraliste_id, p.naziv AS parkiraliste_naziv,
                                   (SELECT c.cijena_po_satu FROM cjenici c WHERE c.parkiraliste_id = p.id
                                      AND c.vrijedi_od <= r.pocetak AND (c.vrijedi_do IS NULL OR c.vrijedi_do > r.pocetak)
                                    ORDER BY c.vrijedi_od DESC LIMIT 1) AS cijena_po_satu,
                                   (SELECT c.dnevni_maksimum FROM cjenici c WHERE c.parkiraliste_id = p.id
                                      AND c.vrijedi_od <= r.pocetak AND (c.vrijedi_do IS NULL OR c.vrijedi_do > r.pocetak)
                                    ORDER BY c.vrijedi_od DESC LIMIT 1) AS dnevni_maksimum
                            FROM rezervacije r
                            JOIN korisnici k ON k.id = r.korisnik_id
                            JOIN parkirna_mjesta m ON m.id = r.mjesto_id
                            JOIN parkiralista p ON p.id = m.parkiraliste_id';

    public function __construct(private readonly Database $db)
    {
    }

    /** Rezervacije kojima je termin prošao bez ulaza postaju "istekla". */
    public function oznaciIstekle(): void
    {
        $this->db->izvrsi(
            "UPDATE rezervacije SET status = 'istekla' WHERE status = 'aktivna' AND kraj <= :sada",
            ['sada' => Vrijeme::zaBazu(Vrijeme::sada())],
        );
    }

    /**
     * @param array{korisnik_id?: ?int, status?: ?string, parkiraliste_id?: ?int, od?: ?DateTimeImmutable, do?: ?DateTimeImmutable} $f
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function popis(array $f, int $limit, int $offset): array
    {
        $u = new Uvjeti();
        if (!empty($f['korisnik_id'])) {
            $u->dodaj('r.korisnik_id = ?', $f['korisnik_id']);
        }
        if (!empty($f['status'])) {
            $u->dodaj('r.status = ?', $f['status']);
        }
        if (!empty($f['parkiraliste_id'])) {
            $u->dodaj('p.id = ?', $f['parkiraliste_id']);
        }
        if (!empty($f['od'])) {
            $u->dodaj('r.pocetak >= ?', Vrijeme::zaBazu($f['od']));
        }
        if (!empty($f['do'])) {
            $u->dodaj('r.pocetak < ?', Vrijeme::zaBazu($f['do']->modify('+1 day')));
        }

        $ukupno = (int) $this->db->vrijednost(
            'SELECT COUNT(*) FROM rezervacije r
             JOIN parkirna_mjesta m ON m.id = r.mjesto_id
             JOIN parkiralista p ON p.id = m.parkiraliste_id
             WHERE ' . $u->sql(),
            $u->parametri(),
        );
        $redovi = $this->db->svi(
            self::SELECT . ' WHERE ' . $u->sql() . ' ORDER BY r.pocetak DESC, r.id DESC LIMIT :limit OFFSET :offset',
            $u->parametri() + ['limit' => $limit, 'offset' => $offset],
        );

        return [$redovi, $ukupno];
    }

    /** @return array<string, mixed>|null */
    public function nadji(int $id): ?array
    {
        return $this->db->jedan(self::SELECT . ' WHERE r.id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed>|null redak zaključan do kraja transakcije */
    public function zakljucaj(int $id): ?array
    {
        return $this->db->jedan(
            'SELECT r.id, r.korisnik_id, r.mjesto_id, r.pocetak, r.kraj, r.status, m.parkiraliste_id
             FROM rezervacije r JOIN parkirna_mjesta m ON m.id = r.mjesto_id
             WHERE r.id = :id FOR UPDATE',
            ['id' => $id],
        );
    }

    public function mjestoImaPreklapanje(int $mjestoId, DateTimeImmutable $od, DateTimeImmutable $do): bool
    {
        return $this->db->vrijednost(
            "SELECT 1 FROM rezervacije WHERE mjesto_id = :m AND status = 'aktivna' AND pocetak < :do AND kraj > :od LIMIT 1",
            ['m' => $mjestoId, 'do' => Vrijeme::zaBazu($do), 'od' => Vrijeme::zaBazu($od)],
        ) !== null;
    }

    public function korisnikImaPreklapanje(int $korisnikId, DateTimeImmutable $od, DateTimeImmutable $do): bool
    {
        return $this->db->vrijednost(
            "SELECT 1 FROM rezervacije WHERE korisnik_id = :k AND status = 'aktivna' AND pocetak < :do AND kraj > :od LIMIT 1",
            ['k' => $korisnikId, 'do' => Vrijeme::zaBazu($do), 'od' => Vrijeme::zaBazu($od)],
        ) !== null;
    }

    /**
     * Aktivna rezervacija na mjestu koja je u tijeku u zadanom trenutku
     * (ulaz je dopušten do 15 minuta prije početka).
     *
     * @return array<string, mixed>|null
     */
    public function aktivnaUTijeku(int $mjestoId, DateTimeImmutable $trenutak): ?array
    {
        return $this->db->jedan(
            "SELECT id, korisnik_id FROM rezervacije
             WHERE mjesto_id = :m AND status = 'aktivna' AND pocetak <= :t1 AND kraj > :t2 LIMIT 1",
            [
                'm'  => $mjestoId,
                't1' => Vrijeme::zaBazu($trenutak->modify('+15 minutes')),
                't2' => Vrijeme::zaBazu($trenutak),
            ],
        );
    }

    public function stvori(int $korisnikId, int $mjestoId, DateTimeImmutable $pocetak, DateTimeImmutable $kraj): int
    {
        return $this->db->umetni(
            'INSERT INTO rezervacije (korisnik_id, mjesto_id, pocetak, kraj) VALUES (:k, :m, :p, :kr)',
            ['k' => $korisnikId, 'm' => $mjestoId, 'p' => Vrijeme::zaBazu($pocetak), 'kr' => Vrijeme::zaBazu($kraj)],
        );
    }

    public function postaviStatus(int $id, string $status): void
    {
        $this->db->izvrsi('UPDATE rezervacije SET status = :s WHERE id = :id', ['s' => $status, 'id' => $id]);
    }
}
