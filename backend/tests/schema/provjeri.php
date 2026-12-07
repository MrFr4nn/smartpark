<?php

declare(strict_types=1);

// Demonstracija provjere prema JSON Schemi:
//   php tests/schema/provjeri.php rezervacija tests/schema/rezervacija-valjana.json
//   php tests/schema/provjeri.php rezervacija tests/schema/rezervacija-nevaljana.json
// (ili: composer validate-schema)

require __DIR__ . '/../../vendor/autoload.php';

use SmartPark\Services\JsonSchemaProvjera;

[$skripta, $shema, $datoteka] = $argv + [null, null, null];
if ($shema === null || $datoteka === null || !is_file($datoteka)) {
    fwrite(STDERR, "Upotreba: php $skripta <shema> <datoteka.json>\n");
    exit(2);
}

$podaci = json_decode((string) file_get_contents($datoteka), true);
$greske = (new JsonSchemaProvjera(__DIR__ . '/../../schemas'))->greske($shema, $podaci);

echo basename($datoteka) . ' prema ' . $shema . '.schema.json: ';
if ($greske === []) {
    echo "VALJANO\n";
    exit(0);
}
echo "NEVALJANO\n";
foreach ($greske as $polje => $poruka) {
    echo "  - $polje: $poruka\n";
}
// nevaljan primjer je očekivan rezultat demonstracije, pa skripta završava bez greške
exit(0);
