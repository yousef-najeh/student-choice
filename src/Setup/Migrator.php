<?php

namespace App\Setup;

use App\Core\DB;

/**
 * Brings a database from an earlier version up to the current schema. Every
 * step checks first, so running it again (or on a fresh database, where
 * database/schema.sql already created everything) does nothing.
 *
 * The one structural change: majors used to be one row per major *at one
 * university*. Now a major is the subject itself (NextStep's model), and the
 * per-university details moved to major_offerings. Existing rows are copied
 * there before the old columns are dropped, so no catalog data is lost.
 */
final class Migrator
{
    /** Columns a major used to have that now belong to its offering. */
    private const OFFERING_COLUMNS = ['institution_id', 'faculty_id', 'credit_hour_price', 'credit_hours', 'admission_average', 'admission_link'];

    /** @param callable(string): void $log */
    public function run(callable $log): void
    {
        $this->addColumns('tawjihi_branches', [
            'code' => 'varchar(32) DEFAULT NULL AFTER `id`',
        ], $log);
        $this->addUnique('tawjihi_branches', 'tawjihi_branches_code_unique', 'code', $log);

        $this->addColumns('institutions', [
            'slug' => 'varchar(64) DEFAULT NULL AFTER `id`',
            'area' => "enum('westbank','gaza') DEFAULT NULL AFTER `official_website`",
            'city_id' => 'bigint unsigned DEFAULT NULL AFTER `area`',
            'founded' => 'smallint unsigned DEFAULT NULL AFTER `city_id`',
            'summary' => 'text AFTER `founded`',
            'strengths' => 'text AFTER `summary`',
        ], $log);
        $this->addUnique('institutions', 'institutions_slug_unique', 'slug', $log);
        if (! $this->foreignKeysOn('institutions', 'city_id')) {
            DB::pdo()->exec('ALTER TABLE `institutions` ADD CONSTRAINT `institutions_city_id_foreign` FOREIGN KEY (`city_id`) REFERENCES `cities` (`id`) ON DELETE SET NULL');
        }

        $this->addColumns('majors', [
            'slug' => 'varchar(64) DEFAULT NULL AFTER `id`',
            'icon' => 'varchar(16) DEFAULT NULL AFTER `field_of_study_id`',
            'summary' => 'text AFTER `icon`',
            'cost_level' => "enum('low','medium','high') DEFAULT NULL AFTER `min_gpa_to_apply`",
            'careers' => 'text AFTER `cost_level`',
            'interests' => 'text AFTER `careers`',
            'skills' => 'text AFTER `interests`',
        ], $log);
        $this->addUnique('majors', 'majors_slug_unique', 'slug', $log);

        $this->moveOfferingColumns($log);

        $this->addColumns('majors', [
            'desires' => 'text AFTER `interests`',
        ], $log);
        $this->addColumns('student_profiles', [
            'desires_result' => 'text AFTER `user_id`',
            'skills_result' => 'text AFTER `desires_result`',
        ], $log);
        $this->addColumns('major_offerings', [
            'price_currency' => "enum('JOD','ILS') NOT NULL DEFAULT 'JOD' AFTER `credit_hour_price`",
        ], $log);
    }

    private function moveOfferingColumns(callable $log): void
    {
        if (! $this->columnExists('majors', 'institution_id')) {
            return;
        }

        // INSERT IGNORE + the (major_id, institution_id) unique key make this safe to repeat
        // if a previous run stopped half-way (MySQL can't roll back ALTER TABLE).
        $copied = DB::statement(
            'INSERT IGNORE INTO `major_offerings`
                (`major_id`, `institution_id`, `faculty_id`, `credit_hour_price`, `credit_hours`, `admission_average`, `admission_link`, `created_at`, `updated_at`)
             SELECT `id`, `institution_id`, `faculty_id`, `credit_hour_price`, `credit_hours`, `admission_average`, `admission_link`, `created_at`, `updated_at`
             FROM `majors` WHERE `institution_id` IS NOT NULL'
        );
        $log("  Copied $copied major/university rows into major_offerings.");

        $this->mergeDuplicateMajors($log);

        foreach (self::OFFERING_COLUMNS as $column) {
            if (! $this->columnExists('majors', $column)) {
                continue;
            }
            foreach ($this->foreignKeysOn('majors', $column) as $constraint) {
                DB::pdo()->exec("ALTER TABLE `majors` DROP FOREIGN KEY `$constraint`");
            }
            DB::pdo()->exec("ALTER TABLE `majors` DROP COLUMN `$column`");
        }
        $log('  Moved per-university columns from majors to major_offerings.');
    }

    /**
     * The old model had one majors row per university, so the same major
     * appears once per university. Keep the lowest id of each name as the
     * major and move the others' offerings and branches onto it.
     */
    private function mergeDuplicateMajors(callable $log): void
    {
        $groups = DB::select('SELECT `name`, MIN(`id`) AS `keep` FROM `majors` GROUP BY `name` HAVING COUNT(*) > 1');

        foreach ($groups as $group) {
            $duplicates = array_column(
                DB::select('SELECT `id` FROM `majors` WHERE `name` = ? AND `id` <> ?', [$group['name'], $group['keep']]),
                'id'
            );
            $in = DB::placeholders($duplicates);
            foreach (['major_offerings', 'major_tawjihi_branch'] as $pivot) {
                // IGNORE: a row the kept major already has stays put and is removed with the duplicate.
                DB::statement("UPDATE IGNORE `$pivot` SET `major_id` = ? WHERE `major_id` IN ($in)", [$group['keep'], ...$duplicates]);
            }
            DB::statement("DELETE FROM `majors` WHERE `id` IN ($in)", $duplicates);
        }

        if ($groups) {
            $log('  Merged ' . count($groups) . ' majors that were listed once per university.');
        }
    }

    private function addColumns(string $table, array $definitions, callable $log): void
    {
        foreach ($definitions as $column => $definition) {
            if (! $this->columnExists($table, $column)) {
                DB::pdo()->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
                $log("  Added $table.$column");
            }
        }
    }

    private function addUnique(string $table, string $index, string $column, callable $log): void
    {
        $exists = DB::value(
            'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        );
        if (! $exists) {
            DB::pdo()->exec("ALTER TABLE `$table` ADD UNIQUE KEY `$index` (`$column`)");
            $log("  Added unique key $index");
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        return DB::value(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        ) > 0;
    }

    /** @return string[] names of the foreign-key constraints on $table.$column */
    private function foreignKeysOn(string $table, string $column): array
    {
        return array_column(DB::select(
            'SELECT `CONSTRAINT_NAME` FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table, $column]
        ), 'CONSTRAINT_NAME');
    }
}
