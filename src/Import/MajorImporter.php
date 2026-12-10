<?php

namespace App\Import;

use App\Core\DB;

/**
 * Replaces the catalog (universities and colleges with their campuses and
 * faculties, majors, the universities offering each major, and the tawjihi
 * branches a major accepts) with the contents of a spreadsheet:
 * database/majors.xlsx by default, one row per major at one institution, 18
 * columns A-R (see EXPECTED_HEADER).
 *
 * It's a replace, not a merge: an institution or major that isn't in the
 * file is removed, and admin edits to the catalog are overwritten. Rows are
 * matched to the existing institutions and majors by name, so those keep
 * their ids. NextStep's own universities and majors (database/nextstep-seed.json)
 * keep their hand-written descriptions, desire types and skills when the file
 * names them; every other major gets its category's (config nextstep.import_fields).
 *
 * The sheet is compiled by hand, so each cell is read leniently and anything
 * that can't be read is left empty rather than guessed: see the parse methods.
 * Rows for graduate degrees are skipped, as the site is for tawjihi students.
 */
final class MajorImporter
{
    public const DEFAULT_FILE = 'database/majors.xlsx';

    public const EXPECTED_HEADER = [
        'A' => 'التخصص', 'B' => 'المؤسسة', 'C' => 'الدرجة العلمية', 'D' => 'نوع المؤسسة',
        'E' => 'المنطقة', 'F' => 'المدينة / الفرع', 'G' => 'الكلية / الوحدة', 'H' => 'مجال الدراسة',
    ];

    private const BACHELOR = 'بكالوريوس';

    private const GRADUATE_DEGREES = ['ماجستير', 'دكتوراه', 'التأهيل التربوي'];

    private const OTHER_CATEGORY = 'أخرى';

    /** Tawjihi branch code => words naming it in the "الفرع المطلوب" column. */
    private const BRANCH_WORDS = [
        'scientific' => ['علمي'],
        'literary' => ['ادبي'],
        'industrial' => ['صناعي'],
        'agricultural' => ['زراعي'],
        'it' => ['تكنولوج', 'معلومات'],
        'commercial' => ['تجاري'],
        'sharia' => ['شرعي'],
        'hospitality' => ['فندقي'],
    ];

    /** Phrases in the branch column that mean every branch is accepted. */
    private const ALL_BRANCHES = ['جميع', 'كافه', 'بدون توجيهي', 'العاشر', 'حسب فرع'];

    private array $seed;

    /** @var array<int, string> city name by id, for the cities a campus can be in */
    private array $cities = [];

    /** @var array<int, array{0: string, 1: int}> [place name, city id]: cities, then villages */
    private array $places = [];

    /**
     * @param callable(string): void $log progress output
     * @return array{institutions: int, majors: int, offerings: int, skipped: string[], warnings: string[]}
     */
    public function import(string $path, callable $log): array
    {
        $rows = (new XlsxReader($path))->rows();
        $this->checkHeader(array_shift($rows) ?? []);
        $this->seed = json_decode(file_get_contents(BASE_PATH . '/database/nextstep-seed.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->loadPlaces();

        $parsed = [];
        $skipped = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2; // sheet row number: the header is row 1
            $name = self::clean($row['A'] ?? null);
            if ($name === null) {
                continue;
            }
            $degree = $this->degree($row['C'] ?? null);
            if ($degree !== null && self::isGraduate($degree)) {
                $skipped[] = "Row {$line} ({$name}): {$degree} is a graduate degree.";

                continue;
            }
            if (self::clean($row['B'] ?? null) === null) {
                $skipped[] = "Row {$line} ({$name}): no institution.";

                continue;
            }
            $parsed[] = $this->parseRow($row, $degree);
        }
        $log('  Read ' . count($parsed) . ' rows (' . count($skipped) . ' skipped).');

        $warnings = [];
        $counts = DB::transaction(function () use ($parsed, &$warnings) {
            DB::statement('DELETE FROM `major_offerings`');
            DB::statement('DELETE FROM `major_tawjihi_branch`');
            DB::statement('DELETE FROM `campuses`');
            DB::statement('DELETE FROM `faculties`');

            $institutionIds = $this->saveInstitutions($parsed, $warnings);
            $offerings = $this->saveMajors($parsed, $institutionIds);
            $this->removeUnused();

            return [
                'institutions' => count(array_unique($institutionIds)),
                'majors' => (int) DB::value('SELECT COUNT(*) FROM `majors`'),
                'offerings' => $offerings,
            ];
        });

        return $counts + ['skipped' => $skipped, 'warnings' => $warnings];
    }

    private function checkHeader(array $header): void
    {
        foreach (self::EXPECTED_HEADER as $column => $expected) {
            $found = trim((string) ($header[$column] ?? ''));
            if ($found !== $expected) {
                throw new \RuntimeException("Unexpected header in column {$column}: expected \"{$expected}\", found \"{$found}\". Aborting so bad data isn't imported.");
            }
        }
    }

    // ---------------------------------------------------------------- parsing

    /** One sheet row as the values to store. */
    private function parseRow(array $row, ?string $degree): array
    {
        $branchCell = $row['L'] ?? null;
        $priceCell = $row['M'] ?? null;
        $hoursCell = $row['N'] ?? null;

        // Some rows are shifted one column: M holds the branches and N the price.
        if (! preg_match('/\d/', ArabicText::digits($priceCell)) && self::currency($hoursCell) !== null) {
            $branchCell = self::clean($branchCell) ?? $priceCell;
            $priceCell = $hoursCell;
            $hoursCell = null;
        }

        [$price, $currency] = self::price($priceCell);
        $average = self::average($row['Q'] ?? null);

        return [
            'name' => preg_replace('/\s+/u', ' ', self::clean($row['A'])),
            'degree' => $degree,
            'institution' => preg_replace('/\s+/u', ' ', self::clean($row['B'])),
            'type' => self::clean($row['D'] ?? null),
            'area' => str_contains((string) ($row['E'] ?? ''), 'غزة') ? 'gaza' : 'westbank',
            'campus' => self::clean($row['F'] ?? null),
            'faculty' => self::clean($row['G'] ?? null),
            'category' => $this->category($row),
            'branches' => self::branches($branchCell),
            'price' => $price,
            'currency' => $currency,
            'hours' => self::hours($hoursCell),
            'average' => $average,
            'min_average' => self::average($row['R'] ?? null) ?? $average,
            'duration' => self::duration($row['P'] ?? null),
            'link' => self::url($row['J'] ?? null),
            'website' => self::url($row['K'] ?? null) ?? self::url($row['J'] ?? null),
        ];
    }

    /** "بكالوريوس في الفلسفة" -> "بكالوريوس"; "دبلوم متوسط" stays. */
    private function degree(?string $cell): ?string
    {
        $degree = self::clean(preg_replace('/\(.*?\)/u', '', (string) $cell));

        return $degree !== null && str_starts_with($degree, self::BACHELOR) ? self::BACHELOR : $degree;
    }

    private static function isGraduate(string $degree): bool
    {
        foreach (self::GRADUATE_DEGREES as $graduate) {
            if (str_contains($degree, $graduate)) {
                return true;
            }
        }

        return false;
    }

    /** The first config nextstep.import_categories rule matching the field (H), else the classification (I), else the name (A). */
    private function category(array $row): string
    {
        foreach (['H', 'I', 'A'] as $column) {
            $words = ArabicText::words($row[$column] ?? null);
            foreach (config('nextstep.import_categories') as [$category, $keywords]) {
                if (ArabicText::anyWordStartsWith($words, $keywords)) {
                    return $category;
                }
            }
        }

        return self::OTHER_CATEGORY;
    }

    /**
     * @return string[]|null branch codes; null when every branch is accepted,
     *                       [] when the cell names none (nothing known)
     */
    private static function branches(?string $cell): ?array
    {
        $text = ArabicText::normalize($cell);
        foreach (self::ALL_BRANCHES as $phrase) {
            if (str_contains($text, $phrase)) {
                return null;
            }
        }

        $words = ArabicText::words($cell);

        return array_keys(array_filter(self::BRANCH_WORDS, fn (array $keywords) => ArabicText::anyWordStartsWith($words, $keywords)));
    }

    /**
     * "220 شيكل", "دينار 35", "24.3" (no currency: dinars, as the universities
     * that leave it out charge in dinars) -> [amount, 'ILS' | 'JOD']. Text such
     * as "غير منشور", "مجانية" or a price only in dollars gives [null, null].
     */
    private static function price(?string $cell): array
    {
        $text = trim(preg_replace('/\(.*?\)/u', '', ArabicText::digits($cell)));
        if ($text === '' || preg_match('/غير|لا يوجد|مجان|رمزي|مكفول|مقطوع/u', $text)) {
            return [null, null];
        }
        $currency = self::currency($text);
        if ($currency === null && preg_match('/دولار|\$/u', $text)) {
            return [null, null];
        }
        if (! preg_match('/\d+(?:\.\d+)?/', str_replace(',', '', $text), $match) || (float) $match[0] <= 0) {
            return [null, null];
        }

        return [(float) $match[0], $currency ?? 'JOD'];
    }

    private static function currency(?string $text): ?string
    {
        return match (true) {
            (bool) preg_match('/شيكل|₪/u', (string) $text) => 'ILS',
            (bool) preg_match('/دينا|دنان/u', (string) $text) => 'JOD',
            default => null,
        };
    }

    /** "132", "72 ساعة", "120 - 130" (the lower bound). A number outside 10-300 (e.g. a year) is ignored. */
    private static function hours(?string $cell): ?int
    {
        if (! preg_match('/\d+/', ArabicText::digits($cell), $match)) {
            return null;
        }

        return $match[0] >= 10 && $match[0] <= 300 ? (int) $match[0] : null;
    }

    /** The lowest tawjihi average in the cell: "70 80" -> 70. Numbers outside 40-100 (years, typos) are ignored. */
    private static function average(?string $cell): ?float
    {
        preg_match_all('/\d+(?:\.\d+)?/', ArabicText::digits($cell), $matches);
        $averages = array_filter(array_map('floatval', $matches[0]), fn (float $n) => $n >= 40 && $n <= 100);

        return $averages ? min($averages) : null;
    }

    /** "حوالي 4سنوات (تقديري؛ …)" -> "حوالي 4 سنوات": notes in brackets or after "؛" are for whoever compiled the sheet. */
    private static function duration(?string $cell): ?string
    {
        $text = preg_replace('/\(.*?\)/u', '', ArabicText::digits($cell));
        $text = preg_replace('/\s*(?:؛|كمدة).*$/su', '', $text);
        $text = preg_replace('/(?<=\p{Arabic})(?=\d)|(?<=\d)(?=\p{Arabic})/u', ' ', $text);
        $text = self::clean($text);

        return $text !== null && mb_strlen($text) <= 40 && ! str_contains($text, 'غير') ? $text : null;
    }

    private static function url(?string $cell): ?string
    {
        $url = self::clean($cell);

        return $url !== null && preg_match('#^https?://\S+$#i', $url) && strlen($url) <= 255 ? $url : null;
    }

    // ----------------------------------------------------------------- cities

    /** NextStep's cities, then every village (so "حرم أبو ديس" finds القدس through the village أبو ديس). */
    private function loadPlaces(): void
    {
        $names = config('nextstep.cities');
        foreach (DB::select('SELECT `id`, `name` FROM `cities` WHERE `name` IN (' . DB::placeholders($names) . ') ORDER BY `id` DESC', $names) as $city) {
            $this->cities[(int) $city['id']] = $city['name'];
        }
        foreach ($this->cities as $id => $name) {
            $this->places[] = [$name, $id];
        }
        foreach (DB::select('SELECT `name`, `city_id` FROM `villages` ORDER BY `id`') as $village) {
            if (isset($this->cities[(int) $village['city_id']])) {
                // "مخيم العروب" is also written as just "العروب".
                foreach (array_unique([$village['name'], preg_replace('/^مخيم\s+/u', '', $village['name'])]) as $name) {
                    $this->places[] = [$name, (int) $village['city_id']];
                }
            }
        }
    }

    /**
     * The cities named in a campus cell such as "طولكرم / رام الله" or
     * "حرم أبو ديس (كلية القدس المهنية)": one per "/"-separated part.
     *
     * @return int[] city ids
     */
    private function campusCities(?string $cell): array
    {
        $ids = [];
        foreach (explode('/', (string) $cell) as $part) {
            if (str_contains($part, 'جميع')) {
                continue; // "جميع المقرات": all campuses, no city
            }
            $id = $this->placeCity($part);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /** config nextstep.import_institution_cities: for institutions whose rows name no city. */
    private function knownCity(string $institution): ?int
    {
        foreach (config('nextstep.import_institution_cities') as $namePart => $city) {
            if (ArabicText::containsPhrase($institution, $namePart)) {
                return array_search($city, $this->cities, true) ?: null;
            }
        }

        return null;
    }

    private function placeCity(string $text): ?int
    {
        foreach ($this->places as [$name, $cityId]) {
            if (ArabicText::containsPhrase($text, $name)) {
                return $cityId;
            }
        }

        return null;
    }

    // ----------------------------------------------------------------- saving

    /**
     * Updates the institutions in the file (matched by name), adds the new
     * ones, deletes the rest, and adds their campuses and faculties.
     *
     * @return array<string, int> institution id by the name in the file
     */
    private function saveInstitutions(array $rows, array &$warnings): array
    {
        $institutions = [];
        foreach ($rows as $row) {
            $institution = &$institutions[$row['institution']];
            $institution['type'] ??= $row['type'];
            $institution['website'] ??= $row['website'];
            $institution['area'] ??= $row['area'];
            foreach ($this->campusCities($row['campus']) as $cityId) {
                $institution['cities'][$cityId] = ($institution['cities'][$cityId] ?? 0) + 1;
            }
            unset($institution);
        }

        // Match first and delete what's left, so a NextStep slug an unmatched row holds is free again.
        $existing = DB::select('SELECT `id`, `name`, `slug` FROM `institutions` ORDER BY `slug` IS NULL, `id`');
        $matched = [];
        foreach (array_keys($institutions) as $name) {
            foreach ($existing as $row) {
                if (! in_array((int) $row['id'], $matched, true) && self::sameInstitution($name, $row['name'])) {
                    $matched[$name] = (int) $row['id'];

                    break;
                }
            }
        }
        foreach ($existing as $row) {
            if (! in_array((int) $row['id'], $matched, true)) {
                DB::delete('institutions', (int) $row['id']);
            }
        }

        $ids = [];
        foreach ($institutions as $name => $info) {
            $seed = $this->seedUniversity($name);
            $cities = $info['cities'] ?? [];
            arsort($cities);
            $cityId = array_key_first($cities)
                ?? $this->placeCity($name)
                ?? $this->knownCity($name)
                ?? ($seed ? array_search($seed['city'], $this->cities, true) ?: null : null);
            if ($cityId === null) {
                $warnings[] = "{$name}: no city found, so the transport estimate can't include it.";
            }

            $values = [
                'name' => $name,
                'institution_type' => $info['type'] ?? $seed['type'] ?? null,
                'official_website' => $info['website'] ?? $seed['website'] ?? null,
                'area' => $info['area'],
                'city_id' => $cityId,
                'founded' => $seed['founded'] ?? null,
                'summary' => $seed['summary'] ?? null,
                'strengths' => $seed ? json_encode($seed['strengths'], JSON_UNESCAPED_UNICODE) : null,
            ];
            if (isset($matched[$name])) {
                $id = $matched[$name];
                DB::update('institutions', $id, $values + ($seed ? ['slug' => $seed['id']] : []));
            } else {
                $id = DB::insert('institutions', $values + ['slug' => $seed['id'] ?? null]);
            }
            $ids[$name] = $id;

            foreach (array_keys($cities) as $campusCityId) {
                DB::insert('campuses', ['institution_id' => $id, 'city_id' => $campusCityId]);
            }
        }

        return $ids;
    }

    /** The NextStep university with this name, if there is one. */
    private function seedUniversity(string $name): ?array
    {
        foreach ($this->seed['universities'] as $university) {
            if (self::sameInstitution($name, $university['name'])) {
                return $university;
            }
        }

        return null;
    }

    /**
     * Whether two spellings name the same institution: "جامعة بوليتكنيك
     * فلسطين – الخليل" and "جامعة بوليتكنك فلسطين" do, "جامعة القدس" and
     * "جامعة القدس المفتوحة" don't, nor do "جامعة فلسطين الأهلية" and
     * "جامعة فلسطين التقنية". Compared with and without a " – city" suffix,
     * ignoring spacing and punctuation, allowing two letters of difference.
     */
    private static function sameInstitution(string $a, string $b): bool
    {
        foreach (self::nameKeys($a) as $keyA) {
            foreach (self::nameKeys($b) as $keyB) {
                if ($keyA === $keyB || (min(strlen($keyA), strlen($keyB)) >= 8 && levenshtein($keyA, $keyB) <= 2)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The name without spacing or punctuation, one byte per letter (in the
     * Arabic single-byte charset) so levenshtein() counts letters, not bytes.
     */
    private static function nameKeys(string $name): array
    {
        $key = fn (string $text) => mb_convert_encoding(preg_replace('/[^\p{L}\p{N}]+/u', '', ArabicText::normalize($text)), 'ISO-8859-6', 'UTF-8');

        return array_unique([$key($name), $key(preg_replace('/\s+[–—-]\s+.*$/u', '', $name))]);
    }

    /**
     * One major per name and degree, with an offering at each institution
     * that teaches it.
     *
     * @param array<string, int> $institutionIds
     * @return int offerings added
     */
    private function saveMajors(array $rows, array $institutionIds): int
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[ArabicText::normalize($row['name']) . '|' . $row['degree']][] = $row;
        }

        $seedMajors = [];
        foreach ($this->seed['majors'] as $major) {
            $seedMajors[ArabicText::normalize($major['name'])] = $major;
        }
        $branchIds = array_column(DB::select('SELECT `id`, `code` FROM `tawjihi_branches` WHERE `code` IS NOT NULL'), 'id', 'code');

        $used = [];
        $offerings = 0;
        foreach ($groups as $group) {
            $first = $group[0];
            $degreeId = $first['degree'] === null ? null : DB::firstOrCreate('degree_levels', ['name' => $first['degree']]);
            $isBachelor = $first['degree'] === null || $first['degree'] === self::BACHELOR;
            $seed = $isBachelor ? $seedMajors[ArabicText::normalize($first['name'])] ?? null : null;
            $defaults = config('nextstep.import_fields')[$first['category']] ?? null;

            $prices = array_filter(array_map(fn (array $row) => self::priceInDinars($row), $group));
            $averages = array_filter(array_column($group, 'min_average'));
            $durations = array_filter(array_column($group, 'duration'));
            $institutionCount = count(array_unique(array_column($group, 'institution')));

            $values = [
                'name' => $first['name'],
                'degree_level_id' => $degreeId,
                'field_of_study_id' => DB::firstOrCreate('fields_of_study', ['name' => $first['category']]),
                'icon' => $seed['icon'] ?? $defaults['icon'] ?? null,
                'summary' => $seed['summary'] ?? self::summary($first['degree'], $institutionCount),
                'study_duration_text' => reset($durations) ?: ($seed['duration'] ?? null),
                'min_gpa_to_apply' => $averages ? min($averages) : ($seed['minGpa'] ?? null),
                'cost_level' => $prices ? self::costLevel(min($prices)) : ($seed['cost'] ?? null),
                'careers' => $seed ? json_encode($seed['careers'], JSON_UNESCAPED_UNICODE) : null,
                'interests' => json_encode($seed['interests'] ?? $defaults['interests'] ?? []),
                'desires' => json_encode($seed['desires'] ?? $defaults['desires'] ?? []),
                'skills' => json_encode($seed['skills'] ?? $defaults['skills'] ?? []),
            ];

            // NextStep's majors were stored without a degree; they're bachelor's.
            $existing = DB::select(
                'SELECT `id` FROM `majors` WHERE `name` = ? AND (`degree_level_id` <=> ? OR (? AND `degree_level_id` IS NULL))
                 ORDER BY `slug` IS NULL, `id`',
                [$first['name'], $degreeId, (int) $isBachelor]
            );
            $majorId = null;
            foreach ($existing as $row) {
                if (! isset($used[$row['id']])) {
                    $majorId = (int) $row['id'];

                    break;
                }
            }
            if ($majorId === null) {
                $majorId = DB::insert('majors', $values);
            } else {
                DB::update('majors', $majorId, $values);
            }
            $used[$majorId] = true;

            // One university accepting every branch makes the major open to all (no rows).
            $branches = in_array(null, array_column($group, 'branches'), true)
                ? []
                : array_unique(array_merge(...array_column($group, 'branches')));
            foreach ($branches as $code) {
                if (isset($branchIds[$code])) {
                    DB::insert('major_tawjihi_branch', ['major_id' => $majorId, 'tawjihi_branch_id' => $branchIds[$code]]);
                }
            }

            $offered = [];
            foreach ($group as $row) {
                $institutionId = $institutionIds[$row['institution']];
                if (isset($offered[$institutionId])) {
                    continue; // the same major listed twice at one institution: the first row wins
                }
                $offered[$institutionId] = true;
                DB::insert('major_offerings', [
                    'major_id' => $majorId,
                    'institution_id' => $institutionId,
                    'faculty_id' => $row['faculty'] === null ? null : DB::firstOrCreate('faculties', ['institution_id' => $institutionId, 'name' => $row['faculty']]),
                    'credit_hour_price' => $row['price'],
                    'price_currency' => $row['currency'] ?? 'JOD',
                    'credit_hours' => $row['hours'],
                    'admission_average' => $row['average'] ?? $row['min_average'],
                    'admission_link' => $row['link'],
                ]);
                $offerings++;
            }
        }

        return $offerings;
    }

    private static function priceInDinars(array $row): ?float
    {
        if ($row['price'] === null) {
            return null;
        }

        return $row['currency'] === 'ILS' ? $row['price'] / config('nextstep.ils_per_jod') : $row['price'];
    }

    private static function costLevel(float $dinarsPerHour): string
    {
        $levels = config('nextstep.import_cost_levels');

        return $dinarsPerHour <= $levels['low'] ? 'low' : ($dinarsPerHour <= $levels['medium'] ? 'medium' : 'high');
    }

    /** e.g. "بكالوريوس · متاح في 5 مؤسسات تعليمية" */
    private static function summary(?string $degree, int $institutions): string
    {
        $where = match (true) {
            $institutions === 1 => 'مؤسسة تعليمية واحدة',
            $institutions === 2 => 'مؤسستين تعليميتين',
            $institutions <= 10 => "{$institutions} مؤسسات تعليمية",
            default => "{$institutions} مؤسسة تعليمية",
        };

        return ($degree ?? self::BACHELOR) . " · متاح في {$where}";
    }

    /**
     * Majors no institution offers any more, and the study fields, degree
     * levels, branch notes ("طلبة البكالوريوس باستثناء…", left by an older
     * import) and cities nothing uses.
     */
    private function removeUnused(): void
    {
        DB::statement('DELETE FROM `majors` WHERE `id` NOT IN (SELECT `major_id` FROM `major_offerings`)');
        DB::statement('DELETE FROM `fields_of_study` WHERE `id` NOT IN (SELECT `field_of_study_id` FROM `majors` WHERE `field_of_study_id` IS NOT NULL)');
        DB::statement('DELETE FROM `degree_levels` WHERE `id` NOT IN (SELECT `degree_level_id` FROM `majors` WHERE `degree_level_id` IS NOT NULL)');
        DB::statement('DELETE FROM `tawjihi_branches` WHERE `code` IS NULL');

        $keep = config('nextstep.cities');
        DB::statement(
            'DELETE FROM `cities` WHERE `name` NOT IN (' . DB::placeholders($keep) . ')
               AND `id` NOT IN (SELECT `city_id` FROM `institutions` WHERE `city_id` IS NOT NULL)
               AND `id` NOT IN (SELECT `city_id` FROM `campuses`)
               AND `id` NOT IN (SELECT `city_id` FROM `villages`)',
            $keep
        );
    }

    private static function clean(mixed $value): ?string
    {
        // Drop any invalid UTF-8 so one bad cell can't break the generated /js/data.js.
        $value = trim(mb_convert_encoding((string) $value, 'UTF-8', 'UTF-8'));

        return $value === '' ? null : $value;
    }
}
