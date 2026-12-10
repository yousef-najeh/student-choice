<?php

namespace App\Import;

/**
 * Loads the catalog from the two spreadsheets: the villages first (the majors
 * import uses them to place campuses such as "حرم أبو ديس" in a city), then
 * the universities and majors. Used by bin/import-catalog.php and, on a new
 * database, by bin/setup.php.
 */
final class CatalogImport
{
    /**
     * @param callable(string): void $log
     * @return bool false if a file couldn't be imported at all
     */
    public static function run(string $majorsPath, string $villagesPath, callable $log): bool
    {
        foreach ([$villagesPath, $majorsPath] as $path) {
            if (! is_file($path)) {
                $log("File not found: {$path}");

                return false;
            }
        }

        try {
            $log('Villages (' . basename($villagesPath) . ')...');
            $villages = (new VillageImporter())->import($villagesPath, replace: true);
            $log("  {$villages['added']} added, {$villages['updated']} updated, {$villages['removed']} removed.");
            if ($villages['centres']) {
                $log("  {$villages['centres']} rows name a city itself, which has no village fare (left out).");
            }
            self::list($log, 'Skipped', $villages['skipped']);

            $log('Universities and majors (' . basename($majorsPath) . ')...');
            $catalog = (new MajorImporter())->import($majorsPath, $log);
            $log("  {$catalog['institutions']} universities and colleges, {$catalog['majors']} majors, {$catalog['offerings']} major-at-a-university rows.");
            self::list($log, 'Skipped', $catalog['skipped']);
            self::list($log, 'Check', $catalog['warnings']);
        } catch (\RuntimeException $e) {
            $log($e->getMessage());

            return false;
        }

        return true;
    }

    private static function list(callable $log, string $title, array $lines): void
    {
        if ($lines) {
            $log("  {$title}:");
            foreach ($lines as $line) {
                $log("    {$line}");
            }
        }
    }
}
