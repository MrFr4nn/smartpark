<?php

declare(strict_types=1);

namespace SmartPark\Core;

use ErrorException;
use SmartPark\External\HttpKlijent;
use SmartPark\External\NominatimKlijent;
use SmartPark\External\OpenMeteoKlijent;
use SmartPark\Repositories\DnevnikRepository;
use SmartPark\Repositories\KategorijaRepository;
use SmartPark\Repositories\KorisnikRepository;
use SmartPark\Repositories\ObavijestRepository;
use SmartPark\Repositories\ParkiralisteRepository;
use SmartPark\Repositories\ParkiranjeRepository;
use SmartPark\Repositories\PrognozaRepository;
use SmartPark\Repositories\RezervacijaRepository;
use SmartPark\Repositories\StatistikaRepository;
use SmartPark\Services\AuthServis;
use SmartPark\Services\Dnevnik;
use SmartPark\Services\GeokodiranjeServis;
use SmartPark\Services\HtmlSanitizer;
use SmartPark\Services\JsonSchemaProvjera;
use SmartPark\Services\KategorijeServis;
use SmartPark\Services\KorisniciServis;
use SmartPark\Services\ObavijestiServis;
use SmartPark\Services\ParkiralistaServis;
use SmartPark\Services\ParkiranjaServis;
use SmartPark\Services\PrijavaLimiter;
use SmartPark\Services\PrognozaServis;
use SmartPark\Services\RezervacijeServis;
use SmartPark\Services\SlikeServis;
use Throwable;

/**
 * Pokretanje aplikacije: konfiguracija, obrada zahtjeva i grešaka te
 * jednostavan spremnik ovisnosti (svaki objekt se stvara jednom, kad zatreba).
 */
final class App
{
    public const PREFIKS = '/api/v1';

    private ?Config $config = null;

    /** @var array<string, object> */
    private array $objekti = [];

    public function __construct(public readonly string $korijen)
    {
    }

    public function obradi(): void
    {
        ini_set('display_errors', '0');
        ini_set('zend.exception_ignore_args', '1'); // argumenti (npr. lozinke) ne ulaze u log
        try {
            $this->config = Config::ucitaj($this->korijen . '/config');
            date_default_timezone_set((string) $this->config->get('app.vremenska_zona', 'Europe/Zagreb'));
            set_error_handler(static function (int $razina, string $poruka, string $datoteka, int $linija): bool {
                if ((error_reporting() & $razina) === 0) {
                    return false; // greška utišana operatorom @
                }
                throw new ErrorException($poruka, 0, $razina, $datoteka, $linija);
            });
            $odgovor = $this->izvrsi(Request::izGlobala());
        } catch (HttpException $e) {
            $odgovor = Response::greska($e);
        } catch (Throwable $e) {
            $this->zapisiGresku($e);
            $odgovor = Response::greska(new HttpException(
                500,
                'GRESKA_POSLUZITELJA',
                'Došlo je do pogreške na poslužitelju. Pokušajte ponovno kasnije.',
            ));
        }

        $odgovor->posalji();
    }

    private function izvrsi(Request $zahtjev): Response
    {
        $putanja = $zahtjev->putanja;
        if ($putanja !== self::PREFIKS && !str_starts_with($putanja, self::PREFIKS . '/')) {
            throw HttpException::nijePronadeno('Tražena putanja ne postoji.');
        }
        $putanja = rtrim(substr($putanja, strlen(self::PREFIKS)), '/');

        $router = new Router();
        (require $this->korijen . '/routes.php')($router);
        [[$klasa, $metoda], $parametri] = $router->pronadi($zahtjev->metoda, $putanja === '' ? '/' : $putanja);

        Session::pokreni($this->https());
        if (Csrf::trebaProvjeru($zahtjev->metoda)) {
            Csrf::provjeri($zahtjev->zaglavlje(Csrf::ZAGLAVLJE));
        }

        return (new $klasa($this))->$metoda($zahtjev, $parametri);
    }

    private function https(): bool
    {
        return (bool) $this->config()->get('app.https', false)
            || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    }

    /** Detalji greške idu samo u log poslužitelja, nikad korisniku. */
    private function zapisiGresku(Throwable $e): void
    {
        $mapa = $this->korijen . '/storage/logs';
        if (!is_dir($mapa)) {
            @mkdir($mapa, 0750, true);
        }
        $zapis = sprintf(
            "[%s] %s: %s u %s:%d\n%s\n\n",
            date('Y-m-d H:i:s'),
            $e::class,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString(),
        );
        @error_log($zapis, 3, $mapa . '/greske-' . date('Y-m-d') . '.log');
    }

    /**
     * @template T of object
     * @param class-string<T> $klasa
     * @param callable(): T $stvori
     * @return T
     */
    private function jednom(string $klasa, callable $stvori): object
    {
        return $this->objekti[$klasa] ??= $stvori();
    }

    // ---- osnovno ----

    public function config(): Config
    {
        return $this->config ??= Config::ucitaj($this->korijen . '/config');
    }

    public function db(): Database
    {
        return $this->jednom(Database::class, fn () => new Database((array) $this->config()->get('db')));
    }

    public function auth(): Auth
    {
        return $this->jednom(Auth::class, fn () => new Auth($this->korisnici()));
    }

    public function storage(string $podmapa): string
    {
        $mapa = $this->korijen . '/storage/' . $podmapa;
        if (!is_dir($mapa)) {
            mkdir($mapa, 0750, true);
        }

        return $mapa;
    }

    // ---- repozitoriji (rad s bazom) ----

    public function korisnici(): KorisnikRepository
    {
        return $this->jednom(KorisnikRepository::class, fn () => new KorisnikRepository($this->db()));
    }

    public function parkiralistaRepo(): ParkiralisteRepository
    {
        return $this->jednom(ParkiralisteRepository::class, fn () => new ParkiralisteRepository($this->db()));
    }

    public function rezervacijeRepo(): RezervacijaRepository
    {
        return $this->jednom(RezervacijaRepository::class, fn () => new RezervacijaRepository($this->db()));
    }

    public function parkiranjaRepo(): ParkiranjeRepository
    {
        return $this->jednom(ParkiranjeRepository::class, fn () => new ParkiranjeRepository($this->db()));
    }

    public function obavijestiRepo(): ObavijestRepository
    {
        return $this->jednom(ObavijestRepository::class, fn () => new ObavijestRepository($this->db()));
    }

    public function kategorijeRepo(): KategorijaRepository
    {
        return $this->jednom(KategorijaRepository::class, fn () => new KategorijaRepository($this->db()));
    }

    public function prognozeRepo(): PrognozaRepository
    {
        return $this->jednom(PrognozaRepository::class, fn () => new PrognozaRepository($this->db()));
    }

    public function statistikaRepo(): StatistikaRepository
    {
        return $this->jednom(StatistikaRepository::class, fn () => new StatistikaRepository($this->db()));
    }

    public function dnevnikRepo(): DnevnikRepository
    {
        return $this->jednom(DnevnikRepository::class, fn () => new DnevnikRepository($this->db()));
    }

    // ---- servisi (poslovna logika) ----

    public function dnevnik(): Dnevnik
    {
        return $this->jednom(Dnevnik::class, fn () => new Dnevnik($this->dnevnikRepo()));
    }

    public function jsonSchema(): JsonSchemaProvjera
    {
        return $this->jednom(JsonSchemaProvjera::class, fn () => new JsonSchemaProvjera($this->korijen . '/schemas'));
    }

    public function authServis(): AuthServis
    {
        return $this->jednom(AuthServis::class, fn () => new AuthServis(
            $this->korisnici(),
            $this->auth(),
            new PrijavaLimiter($this->storage('cache/prijave')),
            $this->jsonSchema(),
        ));
    }

    public function korisniciServis(): KorisniciServis
    {
        return $this->jednom(KorisniciServis::class, fn () => new KorisniciServis($this->korisnici(), $this->dnevnik()));
    }

    public function geokodiranje(): GeokodiranjeServis
    {
        return $this->jednom(GeokodiranjeServis::class, fn () => new GeokodiranjeServis(
            new NominatimKlijent(
                new HttpKlijent(),
                (array) $this->config()->get('vanjski.nominatim'),
                $this->storage('cache') . '/nominatim.lock',
            ),
            $this->parkiralistaRepo(),
        ));
    }

    public function prognoza(): PrognozaServis
    {
        return $this->jednom(PrognozaServis::class, fn () => new PrognozaServis(
            new OpenMeteoKlijent(new HttpKlijent(), (array) $this->config()->get('vanjski.open_meteo')),
            $this->prognozeRepo(),
            (int) $this->config()->get('vanjski.open_meteo.cache_minuta', 30),
        ));
    }

    public function parkiralistaServis(): ParkiralistaServis
    {
        return $this->jednom(ParkiralistaServis::class, fn () => new ParkiralistaServis(
            $this->db(),
            $this->parkiralistaRepo(),
            $this->geokodiranje(),
            $this->dnevnik(),
        ));
    }

    public function rezervacijeServis(): RezervacijeServis
    {
        return $this->jednom(RezervacijeServis::class, fn () => new RezervacijeServis(
            $this->db(),
            $this->rezervacijeRepo(),
            $this->parkiralistaRepo(),
            $this->jsonSchema(),
            $this->dnevnik(),
        ));
    }

    public function parkiranjaServis(): ParkiranjaServis
    {
        return $this->jednom(ParkiranjaServis::class, fn () => new ParkiranjaServis(
            $this->db(),
            $this->parkiranjaRepo(),
            $this->rezervacijeRepo(),
            $this->parkiralistaRepo(),
            $this->korisnici(),
        ));
    }

    public function sanitizer(): HtmlSanitizer
    {
        return $this->jednom(HtmlSanitizer::class, fn () => new HtmlSanitizer($this->storage('cache/htmlpurifier')));
    }

    public function obavijestiServis(): ObavijestiServis
    {
        return $this->jednom(ObavijestiServis::class, fn () => new ObavijestiServis(
            $this->obavijestiRepo(),
            $this->kategorijeRepo(),
            $this->parkiralistaRepo(),
            $this->sanitizer(),
            $this->slikeServis(),
            $this->dnevnik(),
        ));
    }

    public function slikeServis(): SlikeServis
    {
        return $this->jednom(SlikeServis::class, fn () => new SlikeServis(
            $this->db(),
            $this->obavijestiRepo(),
            $this->storage('uploads'),
            (int) $this->config()->get('upload.max_bajtova'),
            (int) $this->config()->get('upload.max_dimenzija'),
            $this->dnevnik(),
        ));
    }

    public function kategorijeServis(): KategorijeServis
    {
        return $this->jednom(KategorijeServis::class, fn () => new KategorijeServis($this->kategorijeRepo(), $this->dnevnik()));
    }
}
