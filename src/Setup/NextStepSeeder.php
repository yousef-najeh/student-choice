<?php

namespace App\Setup;

use App\Core\DB;

/**
 * Loads NextStep's catalog (database/nextstep-seed.json: tawjihi branches,
 * universities, majors) into the database.
 *
 * It only adds what's missing, so re-running setup never undoes an admin's
 * edits: a seeded university or major is recognised by its slug (or, the
 * first time, by an identical name, e.g. a university the Excel import
 * already created) and left alone once it exists.
 */
final class NextStepSeeder
{
    private const REGIONS = ['westbank' => 'الضفة الغربية', 'gaza' => 'قطاع غزة'];

    /** @var array<string, int> tawjihi branch id by NextStep stream code */
    private array $branchIds = [];

    /** @var array<string, int> institution id by NextStep university slug */
    private array $institutionIds = [];

    /** @param callable(string): void $log */
    public function run(callable $log): void
    {
        $seed = json_decode(file_get_contents(BASE_PATH . '/database/nextstep-seed.json'), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($seed, $log) {
            foreach ($seed['streams'] as $stream) {
                $this->branchIds[$stream['id']] = $this->seedStream($stream['id'], $stream['label']);
            }

            foreach (config('nextstep.cities') as $city) {
                $this->cityId($city, 'westbank');
            }

            $added = 0;
            foreach ($seed['universities'] as $university) {
                $added += $this->seedUniversity($university) ? 1 : 0;
            }
            $log("  Universities: $added added, " . (count($seed['universities']) - $added) . ' already there.');

            $added = 0;
            foreach ($seed['majors'] as $major) {
                $added += $this->seedMajor($major) ? 1 : 0;
            }
            $log("  Majors: $added added, " . (count($seed['majors']) - $added) . ' already there.');

            $tagged = $this->backfillDesires($seed['majors']);
            if ($tagged) {
                $log("  Desire types: filled in for $tagged majors that had none.");
            }
        });
    }

    /**
     * The branch row for a stream code. A branch the Excel import created under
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

    /** @return bool whether it was newly added */
    private function seedUniversity(array $u): bool
    {
        $existing = DB::first('SELECT * FROM `institutions` WHERE `slug` = ?', [$u['id']])
            ?? DB::first('SELECT * FROM `institutions` WHERE `slug` IS NULL AND `name` = ?', [$u['name']]);

        $values = [
            'slug' => $u['id'],
            'name' => $u['name'],
            'institution_type' => $u['type'],
            'official_website' => $u['website'],
            'area' => $u['region'],
            'city_id' => $this->cityId($u['city'], $u['region']),
            'founded' => $u['founded'],
            'summary' => $u['summary'],
            'strengths' => json_encode($u['strengths'], JSON_UNESCAPED_UNICODE),
        ];

        if ($existing === null) {
            $this->institutionIds[$u['id']] = DB::insert('institutions', $values);

            return true;
        }

        // Only fill in what's still empty, and attach the slug the first time.
        $fill = array_filter($values, fn ($value, $column) => $existing[$column] === null, ARRAY_FILTER_USE_BOTH);
        if ($fill) {
            DB::update('institutions', $existing['id'], $fill);
        }
        $this->institutionIds[$u['id']] = $existing['id'];

        return false;
    }

    /**
     * Gives majors from before the desires test their desire types: NextStep's
     * own by slug, imported ones by their field of study (config
     * nextstep.import_fields). Only majors whose `desires` is still NULL are
     * touched, so a list an admin saved (even an empty one) is never replaced.
     *
     * @return int how many majors were filled in
     */
    private function backfillDesires(array $seedMajors): int
    {
        $bySlug = array_column($seedMajors, 'desires', 'id');
        $byField = array_map(fn (array $defaults) => $defaults['desires'], config('nextstep.import_fields'));

        $rows = DB::select(
            'SELECT `m`.`id`, `m`.`slug`, `f`.`name` AS `field` FROM `majors` `m`
             LEFT JOIN `fields_of_study` `f` ON `f`.`id` = `m`.`field_of_study_id`
             WHERE `m`.`desires` IS NULL'
        );

        $filled = 0;
        foreach ($rows as $row) {
            $desires = $bySlug[$row['slug'] ?? ''] ?? $byField[$row['field'] ?? ''] ?? null;
            if ($desires !== null) {
                DB::update('majors', $row['id'], ['desires' => json_encode($desires)]);
                $filled++;
            }
        }

        return $filled;
    }

    /** @return bool whether it was newly added */
    private function seedMajor(array $m): bool
    {
        $existing = DB::first('SELECT * FROM `majors` WHERE `slug` = ?', [$m['id']])
            ?? DB::first('SELECT * FROM `majors` WHERE `slug` IS NULL AND `name` = ?', [$m['name']]);

        if ($existing !== null && $existing['slug'] !== null) {
            return false; // seeded before; the admin owns it now
        }

        $values = [
            'slug' => $m['id'],
            'name' => $m['name'],
            'field_of_study_id' => DB::firstOrCreate('fields_of_study', ['name' => $m['category']]),
            'icon' => $m['icon'],
            'summary' => $m['summary'],
            'study_duration_text' => $m['duration'],
            'min_gpa_to_apply' => $m['minGpa'],
            'cost_level' => $m['cost'],
            'careers' => json_encode($m['careers'], JSON_UNESCAPED_UNICODE),
            'interests' => json_encode($m['interests']),
            'desires' => json_encode($m['desires']),
            'skills' => json_encode($m['skills']),
        ];

        if ($existing === null) {
            $majorId = DB::insert('majors', $values);
        } else {
            // Same name as a major the Excel import created: give it NextStep's
            // description, keeping whatever the import already set.
            $majorId = $existing['id'];
            DB::update('majors', $majorId, array_filter($values, fn ($value, $column) => $existing[$column] === null, ARRAY_FILTER_USE_BOTH));
        }

        foreach ($m['universities'] as $slug) {
            if (isset($this->institutionIds[$slug])) {
                DB::statement(
                    'INSERT IGNORE INTO `major_offerings` (`major_id`, `institution_id`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?)',
                    [$majorId, $this->institutionIds[$slug], DB::now(), DB::now()]
                );
            }
        }

        foreach ($m['streams'] as $code) {
            DB::statement(
                'INSERT IGNORE INTO `major_tawjihi_branch` (`major_id`, `tawjihi_branch_id`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?)',
                [$majorId, $this->branchIds[$code], DB::now(), DB::now()]
            );
        }

        return $existing === null;
    }
}
