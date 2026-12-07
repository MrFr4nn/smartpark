<?php

declare(strict_types=1);

namespace SmartPark\Controllers;

use SmartPark\Core\App;
use SmartPark\Core\Auth;
use SmartPark\Core\HttpException;
use SmartPark\Core\Request;
use SmartPark\Core\Validator;
use DateTimeImmutable;
use SmartPark\Core\Vrijeme;

/**
 * Zajednička osnova kontrolera. Kontroleri su tanki: čitaju zahtjev, provjeravaju ovlasti,
 * pozivaju servis i vraćaju odgovor; poslovna logika je u servisima.
 */
abstract class Kontroler
{
    public function __construct(protected readonly App $app)
    {
    }

    protected function auth(): Auth
    {
        return $this->app->auth();
    }

    /**
     * Razdoblje iz parametara od/do (datumi); zadano zadnjih 30 dana.
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    protected function razdoblje(Request $zahtjev): array
    {
        $v = new Validator($zahtjev->query, true);
        $od = $v->datum('od');
        $do = $v->datum('do');
        $v->provjeri();

        $danas = Vrijeme::sada()->setTime(0, 0);
        $do ??= $danas;
        $od ??= $do->modify('-30 days');
        if ($do < $od) {
            throw HttpException::validacija(['do' => 'Datum "do" mora biti nakon datuma "od".']);
        }
        if ($od->diff($do)->days > 3660) {
            throw HttpException::validacija(['od' => 'Razdoblje smije biti najviše 10 godina.']);
        }

        return [$od, $do];
    }
}
