<?php

declare(strict_types=1);

namespace SmartPark\Controllers;

use SmartPark\Core\Auth;
use SmartPark\Core\Request;
use SmartPark\Core\Response;
use SmartPark\Core\Validator;
use SmartPark\Core\Vrijeme;

/** Statistika za administratora: zauzetost, prihodi i razdoblja najveće potražnje. */
final class StatistikaController extends Kontroler
{
    private const DANI = ['ponedjeljak', 'utorak', 'srijeda', 'četvrtak', 'petak', 'subota', 'nedjelja'];

    public function zauzetost(Request $zahtjev): Response
    {
        $this->auth()->zahtijevajUlogu(Auth::ADMIN);
        [$od, $do] = $this->razdoblje($zahtjev);
        $brojDana = $od->diff($do)->days + 1;

        $rezultat = array_map(static function (array $r) use ($brojDana): array {
            $satiDnevno = (Vrijeme::minuteDana($r['radi_do']) - Vrijeme::minuteDana($r['radi_od'])) / 60;
            $kapacitetSati = (int) $r['broj_mjesta'] * $satiDnevno * $brojDana;
            $sati = (int) $r['ukupno_minuta'] / 60;
            $broj = (int) $r['broj_parkiranja'];

            return [
                'parkiraliste'           => ['id' => (int) $r['id'], 'naziv' => $r['naziv']],
                'broj_parkiranja'        => $broj,
                'ukupno_sati'            => round($sati, 1),
                'prosjecno_trajanje_min' => $broj > 0 ? (int) round((int) $r['ukupno_minuta'] / $broj) : 0,
                'broj_rezervacija'       => (int) $r['broj_rezervacija'],
                'iskoristenost_posto'    => $kapacitetSati > 0 ? round($sati / $kapacitetSati * 100, 1) : 0.0,
            ];
        }, $this->app->statistikaRepo()->zauzetost($od, $do));

        return Response::json(['data' => $rezultat, 'meta' => ['od' => $od->format('Y-m-d'), 'do' => $do->format('Y-m-d')]]);
    }

    public function prihodi(Request $zahtjev): Response
    {
        $this->auth()->zahtijevajUlogu(Auth::ADMIN);
        [$od, $do] = $this->razdoblje($zahtjev);
        $v = new Validator($zahtjev->query, true);
        $grupiranje = $v->izbor('grupiranje', ['dan', 'mjesec'], false) ?? 'dan';
        $parkiralisteId = $v->id('parkiraliste_id', false);
        $v->provjeri();

        $repo = $this->app->statistikaRepo();
        $razdoblja = array_map(static fn (array $r): array => [
            'razdoblje'       => $r['razdoblje'],
            'broj_parkiranja' => (int) $r['broj'],
            'iznos'           => round((float) $r['iznos'], 2),
        ], $repo->prihodiPoRazdoblju($od, $do, $grupiranje, $parkiralisteId));
        $poParkiralistima = array_map(static fn (array $r): array => [
            'parkiraliste'    => ['id' => (int) $r['id'], 'naziv' => $r['naziv']],
            'broj_parkiranja' => (int) $r['broj'],
            'iznos'           => round((float) $r['iznos'], 2),
        ], $repo->prihodiPoParkiralistima($od, $do, $parkiralisteId));

        return Response::json([
            'data' => [
                'ukupno'            => round(array_sum(array_column($razdoblja, 'iznos')), 2),
                'razdoblja'         => $razdoblja,
                'po_parkiralistima' => $poParkiralistima,
            ],
            'meta' => ['od' => $od->format('Y-m-d'), 'do' => $do->format('Y-m-d'), 'grupiranje' => $grupiranje],
        ]);
    }

    public function potraznja(Request $zahtjev): Response
    {
        $this->auth()->zahtijevajUlogu(Auth::ADMIN);
        [$od, $do] = $this->razdoblje($zahtjev);
        $p = $this->app->statistikaRepo()->potraznja($od, $do);

        $poSatima = [];
        for ($sat = 0; $sat < 24; $sat++) {
            $poSatima[] = ['sat' => $sat, 'ulasci' => $p['ulasci_sat'][$sat] ?? 0, 'rezervacije' => $p['rez_sat'][$sat] ?? 0];
        }
        $poDanima = [];
        foreach (self::DANI as $i => $naziv) {
            $poDanima[] = ['dan' => $i + 1, 'naziv' => $naziv, 'ulasci' => $p['ulasci_dan'][$i] ?? 0, 'rezervacije' => $p['rez_dan'][$i] ?? 0];
        }

        $zbroj = static fn (array $r): int => $r['ulasci'] + $r['rezervacije'];
        $najSat = array_reduce($poSatima, static fn (?array $n, array $r) => $n === null || $zbroj($r) > $zbroj($n) ? $r : $n);
        $najDan = array_reduce($poDanima, static fn (?array $n, array $r) => $n === null || $zbroj($r) > $zbroj($n) ? $r : $n);
        $imaPodataka = $zbroj($najSat) > 0;

        return Response::json([
            'data' => [
                'po_satima'         => $poSatima,
                'po_danima'         => $poDanima,
                'najveca_potraznja' => $imaPodataka ? ['sat' => $najSat['sat'], 'dan' => $najDan['naziv']] : null,
            ],
            'meta' => ['od' => $od->format('Y-m-d'), 'do' => $do->format('Y-m-d')],
        ]);
    }
}
