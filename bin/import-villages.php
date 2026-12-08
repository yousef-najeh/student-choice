<?php

/**
 * Import villages (for the transport estimate) from a spreadsheet:
 *
 *   php bin/import-villages.php path/to/file.xlsx
 *
 * The sheet needs a header row and four columns:
 *   القرية | المدينة | المسافة (قريبة / متوسطة / بعيدة) | السعر (optional)
 *
 * Safe to run again: a village already in its city is updated, not duplicated.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Import\VillageImporter;

$path = $argv[1] ?? null;

if ($path === null || ! is_file($path)) {
    fwrite(STDERR, "Usage: php bin/import-villages.php path/to/file.xlsx\n");
    exit(1);
}

echo "Reading {$path} ...\n";

try {
    $result = (new VillageImporter())->import($path);
} catch (\RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

echo "{$result['added']} added, {$result['updated']} updated, " . count($result['skipped']) . " skipped.\n";

if ($result['skipped']) {
    echo "\nSkipped:\n";
    foreach ($result['skipped'] as $message) {
        echo "  {$message}\n";
    }
    exit(1);
}
