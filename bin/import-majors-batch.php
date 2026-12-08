<?php

/**
 * Import every .xlsx file in a folder, one after another, using the same
 * format as bin/import-majors.php. A file with a bad header or a row that
 * fails doesn't stop the batch — it's reported and the next file continues.
 *
 *   php bin/import-majors-batch.php path/to/folder
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Import\MajorImporter;

$folder = $argv[1] ?? null;

if ($folder === null || ! is_dir($folder)) {
    fwrite(STDERR, "Usage: php bin/import-majors-batch.php path/to/folder\n");
    exit(1);
}

$files = glob(rtrim($folder, '/\\') . '/*.xlsx');
sort($files);

if (! $files) {
    fwrite(STDERR, "No .xlsx files found in {$folder}\n");
    exit(1);
}

echo 'Found ' . count($files) . " file(s).\n\n";

$totalRows = 0;
$failed = [];

foreach ($files as $path) {
    echo basename($path) . "...\n";
    try {
        $count = (new MajorImporter())->import($path, fn (string $line) => print("  $line\n"));
        echo "  Imported {$count} rows.\n\n";
        $totalRows += $count;
    } catch (\Throwable $e) {
        echo '  FAILED: ' . $e->getMessage() . "\n\n";
        $failed[basename($path)] = $e->getMessage();
    }
}

echo "---\n";
echo (count($files) - count($failed)) . ' / ' . count($files) . " file(s) imported, {$totalRows} rows total.\n";

if ($failed) {
    echo "\nFailed:\n";
    foreach ($failed as $name => $message) {
        echo "  {$name}: {$message}\n";
    }
    exit(1);
}
