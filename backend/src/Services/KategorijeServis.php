<?php

declare(strict_types=1);

namespace SmartPark\Services;

use PDOException;
use SmartPark\Core\Database;
use SmartPark\Core\HttpException;
use SmartPark\Core\Validator;
use SmartPark\Repositories\KategorijaRepository;

/** Kategorije obavijesti. Kategorija koja ima obavijesti ne može se obrisati. */
final class KategorijeServis
{
    public function __construct(
        private readonly KategorijaRepository $kategorije,
        private readonly Dnevnik $dnevnik,
    ) {
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $podaci
     * @return array<string, mixed>
     */
    public function stvori(array $admin, array $podaci): array
    {
        $naziv = $this->naziv($podaci);
        $id = $this->spremi(fn () => $this->kategorije->stvori($naziv));
        $this->dnevnik->zapisi($admin, 'stvaranje', 'kategorija', $id);

        return $this->kategorije->nadji($id);
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $podaci
     * @return array<string, mixed>
     */
    public function uredi(array $admin, int $id, array $podaci): array
    {
        $this->postojeca($id);
        $naziv = $this->naziv($podaci);
        $this->spremi(fn () => $this->kategorije->preimenuj($id, $naziv));
        $this->dnevnik->zapisi($admin, 'izmjena', 'kategorija', $id);

        return $this->kategorije->nadji($id);
    }

    /** @param array<string, mixed> $admin */
    public function obrisi(array $admin, int $id): void
    {
        $this->postojeca($id);
        $broj = $this->kategorije->brojObavijesti($id);
        if ($broj > 0) {
            throw HttpException::sukob('KATEGORIJA_U_UPORABI', sprintf(
                'Kategorija sadrži %d %s i ne može se obrisati. Najprije premjestite ili obrišite obavijesti.',
                $broj,
                $broj === 1 ? 'obavijest' : 'obavijesti',
            ));
        }

        try {
            $this->kategorije->obrisi($id);
        } catch (PDOException $e) {
            // obavijest je dodana između provjere i brisanja; ON DELETE RESTRICT u bazi to sprječava
            if (Database::jeStraniKljuc($e)) {
                throw HttpException::sukob('KATEGORIJA_U_UPORABI', 'Kategorija sadrži obavijesti i ne može se obrisati.');
            }
            throw $e;
        }
        $this->dnevnik->zapisi($admin, 'brisanje', 'kategorija', $id);
    }

    private function postojeca(int $id): void
    {
        if (!$this->kategorije->postoji($id)) {
            throw HttpException::nijePronadeno('Kategorija ne postoji.');
        }
    }

    /** @param array<string, mixed> $podaci */
    private function naziv(array $podaci): string
    {
        $v = new Validator($podaci);
        $v->samoPolja(['naziv']);
        $naziv = $v->tekst('naziv', 2, 80);
        $v->provjeri();

        return $naziv;
    }

    private function spremi(callable $radnja): mixed
    {
        try {
            return $radnja();
        } catch (PDOException $e) {
            if (Database::jeDuplikat($e)) {
                throw HttpException::sukob('SUKOB', 'Kategorija s tim nazivom već postoji.');
            }
            throw $e;
        }
    }
}
