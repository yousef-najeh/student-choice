<?php

namespace App\Import;

use App\Core\DB;

/**
 * Imports the detailed major/institution/scholarship catalog from the provided
 * spreadsheet (18 columns, one row per major-at-an-institution). Column layout
 * is fixed (A-R); see the header check below. Safe to re-run: everything is
 * found-or-created / updated by name, so importing the same file twice just
 * refreshes the data instead of duplicating it.
 *
 * Each row becomes a major (found by name, so a major NextStep already seeded
 * is reused) plus that major's offering at the row's institution, which holds
 * the price, credit hours and admission figures.
 */
final class MajorImporter
{
    public const EXPECTED_HEADER = [
        'A' => 'التخصص', 'B' => 'المؤسسة', 'C' => 'الدرجة العلمية', 'D' => 'نوع المؤسسة',
        'E' => 'المنطقة', 'F' => 'المدينة / الفرع', 'G' => 'الكلية / الوحدة', 'H' => 'مجال الدراسة',
    ];

    /**
     * @param callable(string): void $log progress output
     * @return int number of sheet rows imported
     */
    /** @var array<int, true> majors some row marked open to every branch ("جميع") during this import */
    private array $openToAll = [];

    public function import(string $path, callable $log): int
    {
        $rows = (new XlsxReader($path))->rows();

        $header = array_shift($rows) ?? [];
        foreach (self::EXPECTED_HEADER as $col => $expected) {
            $found = trim((string) ($header[$col] ?? ''));
            if ($found !== $expected) {
                throw new \RuntimeException("Unexpected header in column {$col}: expected \"{$expected}\", found \"{$found}\". Aborting so bad data isn't imported.");
            }
        }

        $count = 0;
        foreach ($rows as $index => $row) {
            if (trim((string) ($row['A'] ?? '')) === '') {
                continue;
            }

            DB::transaction(fn () => $this->importRow($row));
            $count++;

            if ($count % 10 === 0) {
                $log(sprintf('  %d / %d rows', $index + 1, count($rows)));
            }
        }

        return $count;
    }

    private function importRow(array $row): void
    {
        $regionId = $this->findOrCreateByName('regions', $row['E'] ?? null);
        $institutionId = $this->findOrCreateInstitution($row['B'] ?? null, $row['D'] ?? null, $row['K'] ?? null, $row['E'] ?? null);
        $campusCityIds = $this->findOrCreateCampuses($institutionId, $regionId, $row['F'] ?? null);
        $facultyId = $institutionId ? $this->findOrCreateFaculty($institutionId, $row['G'] ?? null) : null;
        $degreeLevelId = $this->findOrCreateByName('degree_levels', $row['C'] ?? null);
        $fieldOfStudyId = $this->findOrCreateByName('fields_of_study', $row['H'] ?? null);
        $branchIds = $this->findOrCreateTawjihiBranches($row['L'] ?? null);
        // Scholarships aren't linked to majors (they're awarded to students by
        // admin, not tied to a specific major), but the catalog of scholarship
        // *types* this institution offers is still worth importing.
        $this->findOrCreateScholarships($row['O'] ?? null);

        if (! $institutionId) {
            return;
        }

        $this->setInstitutionCity($institutionId, $campusCityIds);

        // A diploma and a bachelor's with the same name are different majors.
        // NextStep's own majors (slug, no degree level) are bachelor's programs.
        $name = trim($row['A']);
        $isBachelor = $this->cleanText($row['C'] ?? null) === 'بكالوريوس';
        $major = DB::first(
            'SELECT `id`, `slug` FROM `majors` WHERE `name` = ?
               AND (`degree_level_id` <=> ? OR (? AND `slug` IS NOT NULL AND `degree_level_id` IS NULL))
             ORDER BY `slug` IS NULL LIMIT 1',
            [$name, $degreeLevelId, (int) $isBachelor]
        );
        $price = $this->parseNumber($row['M'] ?? null);
        $defaults = config('nextstep.import_fields')[$this->cleanText($row['H'] ?? null)] ?? null;
        $majorValues = [
            'degree_level_id' => $degreeLevelId,
            'field_of_study_id' => $fieldOfStudyId,
            'study_duration_text' => $this->duration($row['P'] ?? null),
            'min_gpa_to_apply' => $this->parseNumber($row['R'] ?? null),
            // NextStep's own fields, which the sheet doesn't have: derived so
            // imported majors show and score properly in the guidance test.
            'icon' => $defaults['icon'] ?? null,
            'interests' => $defaults ? json_encode($defaults['interests']) : null,
            'desires' => $defaults ? json_encode($defaults['desires']) : null,
            'skills' => $defaults ? json_encode($defaults['skills']) : null,
            'cost_level' => $this->costLevel($price),
            'summary' => $this->summary($row),
        ];

        if ($major === null) {
            $majorId = DB::insert('majors', ['name' => $name] + $majorValues);
        } else {
            // A major spans several sheet rows (one per university), so a row only
            // fills fields that are still empty and never blanks a value another
            // row (or NextStep, or an admin) set.
            $majorId = $major['id'];
            $current = DB::find('majors', $majorId);
            $fill = array_filter($majorValues, fn ($value, $column) => $value !== null && $current[$column] === null, ARRAY_FILTER_USE_BOTH);
            if ($fill) {
                DB::update('majors', $majorId, $fill);
            }
        }

        // Branches add up across the major's rows, except that one university
        // accepting every branch makes the major open to all (no rows).
        // NextStep's own majors keep theirs.
        if ($major === null || $major['slug'] === null) {
            if ($branchIds === null) {
                $this->openToAll[$majorId] = true;
                DB::statement('DELETE FROM `major_tawjihi_branch` WHERE `major_id` = ?', [$majorId]);
            }
            foreach (isset($this->openToAll[$majorId]) ? [] : $branchIds as $branchId) {
                DB::statement(
                    'INSERT IGNORE INTO `major_tawjihi_branch` (`major_id`, `tawjihi_branch_id`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?)',
                    [$majorId, $branchId, DB::now(), DB::now()]
                );
            }
        }

        $offering = [
            'faculty_id' => $facultyId,
            'credit_hour_price' => $price,
            'credit_hours' => $this->parseNumber($row['N'] ?? null),
            'admission_average' => $this->parseNumber($row['Q'] ?? null),
            'admission_link' => $this->cleanText($row['J'] ?? null),
        ];
        $offeringId = DB::value('SELECT `id` FROM `major_offerings` WHERE `major_id` = ? AND `institution_id` = ?', [$majorId, $institutionId]);
        if ($offeringId) {
            DB::update('major_offerings', $offeringId, $offering);
        } else {
            DB::insert('major_offerings', ['major_id' => $majorId, 'institution_id' => $institutionId] + $offering);
        }
    }

    /** "حوالي 4 سنوات (تقديري؛ ...)" -> "حوالي 4 سنوات": the note in brackets is for whoever compiled the sheet. */
    private function duration(?string $cell): ?string
    {
        return $this->cleanText(preg_replace('/\s*\(.*$/u', '', (string) $cell));
    }

    private function costLevel(?float $pricePerHour): ?string
    {
        if ($pricePerHour === null) {
            return null;
        }
        $levels = config('nextstep.import_cost_levels');

        return $pricePerHour <= $levels['low'] ? 'low' : ($pricePerHour <= $levels['medium'] ? 'medium' : 'high');
    }

    /** e.g. "بكالوريوس · العلوم التطبيقية · 129 ساعة معتمدة" */
    private function summary(array $row): ?string
    {
        $hours = $this->parseNumber($row['N'] ?? null);
        $parts = array_filter([
            $this->cleanText($row['C'] ?? null),
            $this->cleanText($row['G'] ?? null),
            $hours ? (int) $hours . ' ساعة معتمدة' : null,
        ]);

        return $parts ? implode(' · ', $parts) : null;
    }

    /** A university's city (shown on its NextStep card) defaults to its first campus's. */
    private function setInstitutionCity(int $institutionId, array $cityIds): void
    {
        if ($cityIds) {
            DB::statement('UPDATE `institutions` SET `city_id` = ? WHERE `id` = ? AND `city_id` IS NULL', [$cityIds[0], $institutionId]);
        }
    }

    private function firstOrCreate(string $table, array $where, array $extra = []): int
    {
        return DB::firstOrCreate($table, $where, $extra);
    }

    private function findOrCreateByName(string $table, ?string $name): ?int
    {
        $name = $this->cleanText($name);

        return $name === null ? null : $this->firstOrCreate($table, ['name' => $name]);
    }

    /** $region is the sheet's region cell; it decides the West Bank / Gaza filter on the universities page. */
    private function findOrCreateInstitution(?string $name, ?string $type, ?string $website, ?string $region): ?int
    {
        $name = $this->cleanText($name);
        if ($name === null) {
            return null;
        }

        // The sheet and NextStep punctuate names differently ("التقنية / خضوري"
        // vs "التقنية – خضوري"), so compare without punctuation and spacing.
        $key = self::nameKey($name);
        foreach (DB::select('SELECT `id`, `name` FROM `institutions`') as $institution) {
            if (self::nameKey($institution['name']) === $key) {
                return (int) $institution['id'];
            }
        }

        return DB::insert('institutions', [
            'name' => $name,
            'institution_type' => $this->cleanText($type),
            'official_website' => $this->cleanText($website),
            'area' => str_contains((string) $region, 'غزة') ? 'gaza' : 'westbank',
        ]);
    }

    private static function nameKey(string $name): string
    {
        return preg_replace('/[\s\/\-–—_.,،]+/u', '', $name);
    }

    private function findOrCreateFaculty(int $institutionId, ?string $name): ?int
    {
        $name = $this->cleanText($name);

        return $name === null ? null : $this->firstOrCreate('faculties', ['institution_id' => $institutionId, 'name' => $name]);
    }

    /**
     * The city column sometimes lists more than one branch, e.g. "طولكرم / رام الله".
     * One campus is created per city.
     *
     * @return int[] the campuses' city ids
     */
    private function findOrCreateCampuses(?int $institutionId, ?int $regionId, ?string $cityCell): array
    {
        if (! $institutionId) {
            return [];
        }

        // "جميع المقرات" (all campuses) names no city; "رام الله (إناث فقط)" -> "رام الله".
        $cityNames = array_map(fn ($name) => trim(preg_replace('/\(.*?\)/u', '', $name)), explode('/', (string) $cityCell));
        $cityNames = array_unique(array_filter($cityNames, fn ($name) => $name !== '' && ! str_contains($name, 'جميع')));
        if (! $cityNames) {
            return [];
        }

        $regionId ??= $this->firstOrCreate('regions', ['name' => 'غير محدد']);

        return array_map(function (string $cityName) use ($institutionId, $regionId) {
            // A city NextStep already knows (in any region) is reused rather than duplicated.
            $cityId = DB::value('SELECT `id` FROM `cities` WHERE `name` = ? LIMIT 1', [$cityName])
                ?? $this->firstOrCreate('cities', ['region_id' => $regionId, 'name' => $cityName]);
            $this->firstOrCreate('campuses', ['institution_id' => $institutionId, 'city_id' => $cityId]);

            return (int) $cityId;
        }, array_values($cityNames));
    }

    /**
     * "جميع فروع الثانوية العامة" (any branch accepted) returns null: the major
     * is then stored with no branches, which the catalog treats as open to
     * every tawjihi branch. An empty cell returns [] (nothing to add).
     *
     * @return int[]|null tawjihi branch ids, or null for "all branches"
     */
    private function findOrCreateTawjihiBranches(?string $cell): ?array
    {
        $cell = $this->cleanText($cell);
        if ($cell === null) {
            return [];
        }
        if (str_contains($cell, 'جميع')) {
            return null;
        }

        // Drop trailing notes like "+ امتحان اللياقة" or "(...)". Best-effort parse.
        $listPart = preg_split('/[+(]/u', $cell)[0];

        // Split on Arabic/Latin commas, and on a "و" ("and") glued directly onto
        // "ال" ("the"), e.g. "العلمي والصناعي والزراعي" -> العلمي / الصناعي / الزراعي.
        $names = array_map(fn ($name) => trim(str_replace('فقط', '', $name)), preg_split('/[،,]|\sو(?=ال)/u', $listPart));
        $names = array_unique(array_filter($names));

        return array_values(array_filter(array_map(fn (string $name) => $this->branchId($name), array_values($names))));
    }

    /**
     * The id of an existing branch, or null for text that isn't one (e.g.
     * "طلبة البكالوريوس باستثناء طلبة التربية"), which would otherwise show up
     * as a bogus option in the guidance test. The sheet writes branches with
     * the article ("العلمي"), NextStep without ("علمي"); both match.
     */
    private function branchId(string $name): ?int
    {
        $bare = preg_replace('/^(و?ال)/u', '', $name);
        $id = DB::value('SELECT `id` FROM `tawjihi_branches` WHERE `name` IN (?, ?, ?) ORDER BY `code` IS NULL LIMIT 1', [$name, $bare, 'ال' . $bare]);

        return $id ? (int) $id : null;
    }

    /**
     * The scholarships cell is free text like "2026-2027: أبناء الشهيد 100%؛ الأوائل
     * 100%؛ ...". It's split into one scholarship per ؛-separated clause, pulling
     * out a discount percentage where present.
     */
    private function findOrCreateScholarships(?string $cell): void
    {
        $cell = $this->cleanText($cell);
        if ($cell === null) {
            return;
        }

        // Strip a leading "YYYY-YYYY: " academic-year label if present.
        $cell = preg_replace('/^\d{4}-\d{4}:\s*/u', '', $cell);

        foreach (array_filter(array_map('trim', explode('؛', $cell))) as $clause) {
            $discount = null;
            if (preg_match('/(\d+)\s*%/u', $clause, $m)) {
                $discount = (float) $m[1];
            }

            $name = mb_strwidth($clause, 'UTF-8') <= 250 ? $clause : rtrim(mb_strimwidth($clause, 0, 250, '', 'UTF-8'));

            $this->firstOrCreate('scholarships', ['name' => $name], ['description' => $clause, 'discount_percentage' => $discount]);
        }
    }

    private function parseNumber(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        // Pull the first number out of strings like "حوالي 4 سنوات".
        if (preg_match('/\d+(\.\d+)?/', (string) $value, $m)) {
            return (float) $m[0];
        }

        return null;
    }

    private function cleanText(mixed $value): ?string
    {
        // Drop any invalid UTF-8 so one bad cell can't break the generated /js/data.js.
        $value = trim(mb_convert_encoding((string) $value, 'UTF-8', 'UTF-8'));

        return $value === '' ? null : $value;
    }
}
