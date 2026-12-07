<?php

declare(strict_types=1);

namespace SmartPark\Repositories;

use DateTimeImmutable;
use SmartPark\Core\Database;
use SmartPark\Core\Vrijeme;

/** Upiti za statistiku. Razdoblje je [od, do + 1 dan). */
final class StatistikaRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array{0: string, 1: string} */
    private static function granice(DateTimeImmutable $od, DateTimeImmutable $do): array
    {
        return [Vrijeme::zaBazu($od), Vrijeme::zaBazu($do->modify('+1 day'))];
    }

    /** @return list<array<string, mixed>> */
    public function zauzetost(DateTimeImmutable $od, DateTimeImmutable $do): array
    {
        [$pocetak, $kraj] = self::granice($od, $do);

        return $this->db->svi(
            "SELECT p.id, p.naziv, p.radi_od, p.radi_do,
                    (SELECT COUNT(*) FROM parkirna_mjesta m WHERE m.parkiraliste_id = p.id AND m.aktivno = 1) AS broj_mjesta,
                    COALESCE(pk.broj, 0) AS broj_parkiranja,
                    COALESCE(pk.minute, 0) AS ukupno_minuta,
                    COALESCE(rz.broj, 0) AS broj_rezervacija
             FROM parkiralista p
             LEFT JOIN (
                 SELECT m.parkiraliste_id, COUNT(*) AS broj,
                        SUM(TIMESTAMPDIFF(MINUTE, x.ulaz, COALESCE(x.izlaz, :sada))) AS minute
                 FROM parkiranja x JOIN parkirna_mjesta m ON m.id = x.mjesto_id
                 WHERE x.ulaz >= :od1 AND x.ulaz < :do1
                 GROUP BY m.parkiraliste_id
             ) pk ON pk.parkiraliste_id = p.id
             LEFT JOIN (
                 SELECT m.parkiraliste_id, COUNT(*) AS broj
                 FROM rezervacije r JOIN parkirna_mjesta m ON m.id = r.mjesto_id
                 WHERE r.pocetak >= :od2 AND r.pocetak < :do2 AND r.status <> 'otkazana'
                 GROUP BY m.parkiraliste_id
             ) rz ON rz.parkiraliste_id = p.id
             WHERE p.aktivno = 1
             ORDER BY broj_parkiranja DESC, ukupno_minuta DESC, p.naziv",
            ['sada' => Vrijeme::zaBazu(Vrijeme::sada()), 'od1' => $pocetak, 'do1' => $kraj, 'od2' => $pocetak, 'do2' => $kraj],
        );
    }

    /** @return list<array<string, mixed>> */
    public function prihodiPoRazdoblju(DateTimeImmutable $od, DateTimeImmutable $do, string $grupiranje, ?int $parkiralisteId): array
    {
        [$pocetak, $kraj] = self::granice($od, $do);
        // format je jedna od dvije fiksne vrijednosti (ne dolazi od korisnika)
        $format = $grupiranje === 'mjesec' ? "'%Y-%m'" : "'%Y-%m-%d'";
        $parametri = ['od' => $pocetak, 'do' => $kraj];
        $uvjet = '';
        if ($parkiralisteId !== null) {
            $uvjet = ' AND m.parkiraliste_id = :p';
            $parametri['p'] = $parkiralisteId;
        }

        return $this->db->svi(
            'SELECT DATE_FORMAT(x.izlaz, ' . $format . ') AS razdoblje, COUNT(*) AS broj, SUM(x.iznos) AS iznos
             FROM parkiranja x JOIN parkirna_mjesta m ON m.id = x.mjesto_id
             WHERE x.izlaz IS NOT NULL AND x.izlaz >= :od AND x.izlaz < :do' . $uvjet . '
             GROUP BY razdoblje ORDER BY razdoblje',
            $parametri,
        );
    }

    /** @return list<array<string, mixed>> */
    public function prihodiPoParkiralistima(DateTimeImmutable $od, DateTimeImmutable $do, ?int $parkiralisteId): array
    {
        [$pocetak, $kraj] = self::granice($od, $do);
        $parametri = ['od' => $pocetak, 'do' => $kraj];
        $uvjet = '';
        if ($parkiralisteId !== null) {
            $uvjet = ' AND p.id = :p';
            $parametri['p'] = $parkiralisteId;
        }

        return $this->db->svi(
            'SELECT p.id, p.naziv, COUNT(*) AS broj, SUM(x.iznos) AS iznos
             FROM parkiranja x
             JOIN parkirna_mjesta m ON m.id = x.mjesto_id
             JOIN parkiralista p ON p.id = m.parkiraliste_id
             WHERE x.izlaz IS NOT NULL AND x.izlaz >= :od AND x.izlaz < :do' . $uvjet . '
             GROUP BY p.id, p.naziv ORDER BY iznos DESC',
            $parametri,
        );
    }

    /**
     * Broj ulazaka i početaka rezervacija po satu (0–23) i danu u tjednu (WEEKDAY: 0 = ponedjeljak).
     *
     * @return array{ulasci_sat: array<int, int>, ulasci_dan: array<int, int>, rez_sat: array<int, int>, rez_dan: array<int, int>}
     */
    public function potraznja(DateTimeImmutable $od, DateTimeImmutable $do): array
    {
        [$pocetak, $kraj] = self::granice($od, $do);
        $grupiraj = function (string $sql) use ($pocetak, $kraj): array {
            $rez = [];
            foreach ($this->db->svi($sql, ['od' => $pocetak, 'do' => $kraj]) as $r) {
                $rez[(int) $r['k']] = (int) $r['broj'];
            }

            return $rez;
        };

        return [
            'ulasci_sat' => $grupiraj('SELECT HOUR(ulaz) AS k, COUNT(*) AS broj FROM parkiranja WHERE ulaz >= :od AND ulaz < :do GROUP BY k'),
            'ulasci_dan' => $grupiraj('SELECT WEEKDAY(ulaz) AS k, COUNT(*) AS broj FROM parkiranja WHERE ulaz >= :od AND ulaz < :do GROUP BY k'),
            'rez_sat'    => $grupiraj("SELECT HOUR(pocetak) AS k, COUNT(*) AS broj FROM rezervacije WHERE status <> 'otkazana' AND pocetak >= :od AND pocetak < :do GROUP BY k"),
            'rez_dan'    => $grupiraj("SELECT WEEKDAY(pocetak) AS k, COUNT(*) AS broj FROM rezervacije WHERE status <> 'otkazana' AND pocetak >= :od AND pocetak < :do GROUP BY k"),
        ];
    }
}
