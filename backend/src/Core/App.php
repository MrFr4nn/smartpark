<?php

declare(strict_types=1);

namespace SmartPark\Core;

use ErrorException;
use SmartPark\External\HttpKlijent;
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
use SmartPark\Services\HtmlSanitizer;
use SmartPark\Services\JsonSchemaProvjera;
use SmartPark\Services\KategorijeServis;
use SmartPark\Services\KorisniciServis;
use SmartPark\Services\ObavijestiServis;
use SmartPark\Services\ParkiralistaServis;
use SmartPark\Services\ParkiranjaServis;
use SmartPark\Services\PrognozaServis;
use SmartPark\Services\RezervacijeServis;
use SmartPark\Services\SlikeServis;
use Throwable;

/**
 * Pokretanje aplikacije. Za svaki zahtjev:
 * 1. učita konfiguraciju i stvori sve objekte (sastavi),
 * 2. pronađe rutu, pokrene sesiju i provjeri CSRF token (izvrsi),
 * 3. pozove kontroler i pošalje odgovor; svaka greška postaje JSON odgovor (obradi).
 *
 * Kontroleri do repozitorija i servisa dolaze preko svojstava, npr. $this->app->obavijestiServis.
 */
final class App
{
    public const PREFIKS = '/api/v1';

    public readonly Config $config;
    public readonly Database $db;
    public readonly Auth $auth;

    // repozitoriji: SQL upiti
    public readonly KorisnikRepository $korisnici;
    public readonly ParkiralisteRepository $parkiralistaRepo;
    public readonly RezervacijaRepository $rezervacijeRepo;
    public readonly ParkiranjeRepository $parkiranjaRepo;
    public readonly ObavijestRepository $obavijestiRepo;
    public readonly KategorijaRepository $kategorijeRepo;
    public readonly StatistikaRepository $statistikaRepo;
    public readonly DnevnikRepository $dnevnikRepo;

    // servisi: poslovna logika
    public readonly Dnevnik $dnevnik;
    public readonly AuthServis $authServis;
    public readonly KorisniciServis $korisniciServis;
    public readonly PrognozaServis $prognoza;
    public readonly ParkiralistaServis $parkiralistaServis;
    public readonly RezervacijeServis $rezervacijeServis;
    public readonly ParkiranjaServis $parkiranjaServis;
    public readonly SlikeServis $slikeServis;
    public readonly ObavijestiServis $obavijestiServis;
    public readonly KategorijeServis $kategorijeServis;

    public function __construct(private readonly string $korijen)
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
            $this->sastavi();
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

    /** Stvara sve objekte aplikacije. Veza s bazom otvara se tek pri prvom upitu. */
    private function sastavi(): void
    {
        $c = $this->config;
        foreach (['uploads', 'cache/htmlpurifier'] as $mapa) {
            if (!is_dir($this->korijen . '/storage/' . $mapa)) {
                mkdir($this->korijen . '/storage/' . $mapa, 0750, true);
            }
        }
        $this->db = new Database((array) $c->get('db'));

        $this->korisnici = new KorisnikRepository($this->db);
        $this->parkiralistaRepo = new ParkiralisteRepository($this->db);
        $this->rezervacijeRepo = new RezervacijaRepository($this->db);
        $this->parkiranjaRepo = new ParkiranjeRepository($this->db);
        $this->obavijestiRepo = new ObavijestRepository($this->db);
        $this->kategorijeRepo = new KategorijaRepository($this->db);
        $this->statistikaRepo = new StatistikaRepository($this->db);
        $this->dnevnikRepo = new DnevnikRepository($this->db);

        $this->auth = new Auth($this->korisnici);
        $this->dnevnik = new Dnevnik($this->dnevnikRepo);
        $schema = new JsonSchemaProvjera($this->korijen . '/schemas');

        $this->authServis = new AuthServis($this->korisnici, $this->auth, $schema);
        $this->korisniciServis = new KorisniciServis($this->korisnici, $this->dnevnik);
        $this->prognoza = new PrognozaServis(
            new OpenMeteoKlijent(new HttpKlijent(), (array) $c->get('vanjski.open_meteo')),
            new PrognozaRepository($this->db),
            (int) $c->get('vanjski.open_meteo.cache_minuta', 30),
        );
        $this->parkiralistaServis = new ParkiralistaServis($this->db, $this->parkiralistaRepo, $this->dnevnik);
        $this->rezervacijeServis = new RezervacijeServis(
            $this->db, $this->rezervacijeRepo, $this->parkiralistaRepo, $schema, $this->dnevnik,
        );
        $this->parkiranjaServis = new ParkiranjaServis(
            $this->db, $this->parkiranjaRepo, $this->rezervacijeRepo, $this->parkiralistaRepo, $this->korisnici,
        );
        $this->slikeServis = new SlikeServis(
            $this->db,
            $this->obavijestiRepo,
            $this->korijen . '/storage/uploads',
            (int) $c->get('upload.max_bajtova'),
            (int) $c->get('upload.max_dimenzija'),
            $this->dnevnik,
        );
        $this->obavijestiServis = new ObavijestiServis(
            $this->obavijestiRepo,
            $this->kategorijeRepo,
            $this->parkiralistaRepo,
            new HtmlSanitizer($this->korijen . '/storage/cache/htmlpurifier'),
            $this->slikeServis,
            $this->dnevnik,
        );
        $this->kategorijeServis = new KategorijeServis($this->kategorijeRepo, $this->dnevnik);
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

        $https = (bool) $this->config->get('app.https', false)
            || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        Session::pokreni($https);
        if (Csrf::trebaProvjeru($zahtjev->metoda)) {
            Csrf::provjeri($zahtjev->zaglavlje(Csrf::ZAGLAVLJE));
        }

        return (new $klasa($this))->$metoda($zahtjev, $parametri);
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
}
