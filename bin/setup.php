<?php

/**
 * One-time (and safe to repeat) setup:
 *   1. creates the database named in .env if it doesn't exist,
 *   2. creates any missing tables from database/schema.sql,
 *   3. upgrades a database from an earlier version (src/Setup/Migrator.php),
 *   4. loads the tawjihi branches, cities and (while that table is empty) the
 *      city-to-city fares,
 *   5. on a new database, imports the universities, majors and villages from
 *      database/majors.xlsx and database/villages.xlsx (later, run
 *      bin/import-catalog.php to load changed files),
 *   6. creates the admin account if there isn't one with that email yet.
 *
 *   php bin/setup.php
 *
 * There is no public admin sign-up by design; this is the only way to get the
 * first admin.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Core\Auth;
use App\Core\DB;
use App\Import\CatalogImport;
use App\Import\MajorImporter;
use App\Import\VillageImporter;
use App\Setup\Migrator;
use App\Setup\NextStepSeeder;
use App\Setup\TransportSeeder;

const ADMIN_EMAIL = 'admin@student-choice.test';
const ADMIN_PASSWORD = 'password';

$database = config('database.database');

try {
    DB::connect(false)->exec("CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (\PDOException $e) {
    fwrite(STDERR, "Could not connect to MySQL: {$e->getMessage()}\nCheck the DB_* settings in .env and that MySQL is running.\n");
    exit(1);
}
echo "Database `$database` is ready.\n";

$schema = file_get_contents(BASE_PATH . '/database/schema.sql');
$schema = preg_replace('/^--.*$/m', '', $schema);
foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
    DB::pdo()->exec($statement);
}
echo "Tables are created.\n";

$log = fn (string $line) => print("$line\n");

(new Migrator())->run($log);
echo "Schema is up to date.\n";

(new NextStepSeeder())->run($log);
(new TransportSeeder())->run($log);

if ((int) DB::value('SELECT COUNT(*) FROM `institutions`') === 0) {
    $imported = CatalogImport::run(
        BASE_PATH . '/' . MajorImporter::DEFAULT_FILE,
        BASE_PATH . '/' . VillageImporter::DEFAULT_FILE,
        fn (string $line) => print("  $line\n")
    );
    if (! $imported) {
        fwrite(STDERR, "The catalog import failed. Fix the problem above, then run: php bin/import-catalog.php\n");
        exit(1);
    }
} else {
    echo "  Universities and majors: already there (run php bin/import-catalog.php to load the spreadsheets again).\n";
}
echo "Catalog is loaded.\n";

if (DB::value('SELECT COUNT(*) FROM `users` WHERE `email` = ?', [ADMIN_EMAIL]) > 0) {
    echo 'Admin account ' . ADMIN_EMAIL . " already exists (left unchanged).\n";
} else {
    DB::insert('users', [
        'name' => 'Admin',
        'email' => ADMIN_EMAIL,
        'password' => Auth::hashPassword(ADMIN_PASSWORD),
        'role' => 'admin',
    ]);
    echo 'Created admin account ' . ADMIN_EMAIL . ' / ' . ADMIN_PASSWORD . ".\n";
}
