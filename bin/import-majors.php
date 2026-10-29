<?php

/**
 * Import majors, institutions, campuses, and scholarships from the Excel catalog.
 *
 *   php bin/import-majors.php [path/to/file.xlsx]
 *
 * With no path, imports the bundled spreadsheet in the project root.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Import\MajorImporter;

$path = $argv[1] ?? BASE_PATH . '/جامعه خضوري.xlsx';

if (! file_exists($path)) {
    fwrite(STDERR, "File not found: {$path}\n");
    exit(1);
}

echo "Reading {$path} ...\n";

try {
    $count = (new MajorImporter())->import($path, fn (string $line) => print("$line\n"));
} catch (\RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

echo "\nImported {$count} rows (one major at one university each).\n";
