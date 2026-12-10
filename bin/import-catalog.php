<?php

/**
 * Replaces the site's catalog with the two spreadsheets in database/:
 *
 *   php bin/import-catalog.php
 *
 *   - villages.xlsx: the villages around each city, for the transport estimate;
 *   - majors.xlsx: the universities and colleges, their majors, prices,
 *     credit hours and admission averages.
 *
 * Anything that isn't in the files is removed, and admin edits to
 * universities, majors and villages are overwritten. Student accounts, saved
 * results and feedback are kept. Safe to run again. Other files can be given:
 *
 *   php bin/import-catalog.php --majors=path/to/majors.xlsx --villages=path/to/villages.xlsx
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Import\CatalogImport;
use App\Import\MajorImporter;
use App\Import\VillageImporter;

$options = getopt('', ['majors:', 'villages:']);

$ok = CatalogImport::run(
    $options['majors'] ?? BASE_PATH . '/' . MajorImporter::DEFAULT_FILE,
    $options['villages'] ?? BASE_PATH . '/' . VillageImporter::DEFAULT_FILE,
    fn (string $line) => print("$line\n")
);

exit($ok ? 0 : 1);
