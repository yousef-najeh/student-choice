<?php

namespace App\Setup;

use App\Core\DB;

/**
 * Loads NextStep's fixed lists into the database: the tawjihi branches
 * (database/nextstep-seed.json "streams") and the cities a student can live
 * in (config nextstep.cities). It only adds what's missing.
 *
 * Universities and majors come from the catalog import instead
 * (bin/import-catalog.php), which also uses nextstep-seed.json's universities
 * and majors for their hand-written descriptions.
 */
final class NextStepSeeder
{
    private const REGIONS = ['westbank' => 'الضفة الغربية', 'gaza' => 'قطاع غزة'];

    /** @param callable(string): void $log */
    public function run(callable $log): void
    {
        $seed = json_decode(file_get_contents(BASE_PATH . '/database/nextstep-seed.json'), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($seed) {
            foreach ($seed['streams'] as $stream) {
                $this->seedStream($stream['id'], $stream['label']);
            }

            foreach (config('nextstep.cities') as $city) {
                $this->cityId($city, 'westbank');
            }
        });
        $log('  Tawjihi branches and cities are there.');
    }

    /**
     * The branch row for a stream code. A branch an older import created under
     * the same label (also "العلمي" for "علمي") is merged into it, so majors
     * linked to either end up on the coded one.
     */
    private function seedStream(string $code, string $label): int
    {
        $id = DB::value('SELECT `id` FROM `tawjihi_branches` WHERE `code` = ?', [$code]);

        // The exact label first, so it's the one that keeps its row if there's no coded row yet.
        $duplicates = DB::select(
            'SELECT `id` FROM `tawjihi_branches` WHERE `code` IS NULL AND `name` IN (?, ?) ORDER BY `name` = ? DESC',
            [$label, 'ال' . $label, $label]
        );
        foreach ($duplicates as $duplicate) {
            if (! $id) {
                DB::update('tawjihi_branches', $duplicate['id'], ['code' => $code, 'name' => $label]);
                $id = $duplicate['id'];

                continue;
            }
            DB::statement('UPDATE IGNORE `major_tawjihi_branch` SET `tawjihi_branch_id` = ? WHERE `tawjihi_branch_id` = ?', [$id, $duplicate['id']]);
            DB::delete('tawjihi_branches', $duplicate['id']);
        }

        return (int) ($id ?: DB::insert('tawjihi_branches', ['code' => $code, 'name' => $label]));
    }

    private function cityId(string $name, string $area): int
    {
        $id = DB::value('SELECT `id` FROM `cities` WHERE `name` = ? LIMIT 1', [$name]);
        if ($id) {
            return (int) $id;
        }

        $regionId = DB::firstOrCreate('regions', ['name' => self::REGIONS[$area]]);

        return DB::insert('cities', ['region_id' => $regionId, 'name' => $name]);
    }
}
