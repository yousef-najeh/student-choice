<?php

namespace App\Import;

use App\Core\DB;

/**
 * Imports villages (for the transport estimate) from a spreadsheet with a
 * header row: database/villages.xlsx by default. Columns are found by their
 * header, so both of these layouts work:
 *
 *   المحافظة | القرية/البلدة | مركز المحافظة | … | تصنيف البُعد | تكلفة المواصلات (شيكل)
 *   القرية | المدينة | المسافة | السعر
 *
 * The distance is قريبة, متوسطة (البعد) or بعيدة. A price equal to that
 * level's price (config nextstep.transport.village_prices) is stored as "use
 * the level's price"; any other price is kept as the village's own.
 *
 * A village is recognised by its city and name, so importing again updates it
 * instead of adding it twice. With $replace, villages missing from the file
 * are deleted. Rows that can't be imported are skipped and reported, never
 * guessed at, and cities are never created here.
 */
final class VillageImporter
{
    public const DEFAULT_FILE = 'database/villages.xlsx';

    /** Header text for each column, as written in either layout. */
    private const COLUMNS = [
        'village' => ['القرية/البلدة', 'القرية'],
        'city' => ['مركز المحافظة', 'المدينة'],
        'governorate' => ['المحافظة'],
        'distance' => ['تصنيف البعد', 'المسافة'],
        'price' => ['تكلفة المواصلات (شيكل)', 'السعر'],
    ];

    private const REQUIRED = ['village', 'city', 'distance'];

    private const DISTANCES = [
        'قريبه' => 'close', 'قريب' => 'close',
        'متوسطه' => 'medium', 'متوسط' => 'medium', 'متوسطه البعد' => 'medium',
        'بعيده' => 'far', 'بعيد' => 'far',
    ];

    /**
     * @return array{added: int, updated: int, removed: int, centres: int, skipped: string[]}
     *               centres: rows naming a city itself, which needs no village
     */
    public function import(string $path, bool $replace = false): array
    {
        $rows = (new XlsxReader($path))->rows();
        $columns = $this->columns(array_shift($rows) ?? []);

        $cities = array_column(DB::select('SELECT `id`, `name` FROM `cities` ORDER BY `id` DESC'), 'id', 'name');
        $levelPrices = config('nextstep.transport.village_prices');
        $result = ['added' => 0, 'updated' => 0, 'removed' => 0, 'centres' => 0, 'skipped' => []];
        $kept = [];

        DB::transaction(function () use ($rows, $columns, $cities, $levelPrices, $replace, &$result, &$kept) {
            foreach ($rows as $index => $row) {
                $cell = fn (string $field) => trim((string) ($row[$columns[$field] ?? ''] ?? ''));
                $name = $cell('village');
                if ($name === '') {
                    continue;
                }
                $line = $index + 2; // sheet row number: the header is row 1

                $cityId = $this->cityId($cities, $cell('city'), $cell('governorate'));
                if ($cityId === null) {
                    $result['skipped'][] = "Row {$line} ({$name}): city \"{$cell('city')}\" doesn't exist.";

                    continue;
                }
                $cityName = array_search($cityId, $cities);
                if (ArabicText::normalize($name) === ArabicText::normalize($cityName)) {
                    $result['centres']++;

                    continue;
                }
                if (str_ends_with($name, '؟') || str_ends_with($name, '?')) {
                    $result['skipped'][] = "Row {$line} ({$name}): marked with a question mark as uncertain.";

                    continue;
                }
                if (preg_match('/^(?:ال)?(?:جامعة|كلية)/u', $name)) {
                    $result['skipped'][] = "Row {$line} ({$name}): a university or college, not a village.";

                    continue;
                }

                $distance = self::DISTANCES[ArabicText::normalize($cell('distance'))] ?? null;
                if ($distance === null) {
                    $result['skipped'][] = "Row {$line} ({$name}): distance \"{$cell('distance')}\" isn't قريبة, متوسطة or بعيدة.";

                    continue;
                }
                $price = $cell('price');
                if ($price !== '' && (! is_numeric($price) || $price < 0)) {
                    $result['skipped'][] = "Row {$line} ({$name}): price \"{$price}\" isn't a number.";

                    continue;
                }

                $values = [
                    'distance' => $distance,
                    'custom_price' => $price === '' || (float) $price === (float) $levelPrices[$distance] ? null : (float) $price,
                ];
                $id = DB::value('SELECT `id` FROM `villages` WHERE `city_id` = ? AND `name` = ?', [$cityId, $name]);
                if ($id) {
                    DB::update('villages', (int) $id, $values);
                    $result['updated']++;
                } else {
                    $id = DB::insert('villages', ['city_id' => $cityId, 'name' => $name] + $values);
                    $result['added']++;
                }
                $kept[] = (int) $id;
            }

            if ($replace) {
                $stale = $kept
                    ? DB::select('SELECT `id` FROM `villages` WHERE `id` NOT IN (' . DB::placeholders($kept) . ')', $kept)
                    : DB::select('SELECT `id` FROM `villages`');
                foreach ($stale as $village) {
                    DB::delete('villages', $village['id']);
                }
                $result['removed'] = count($stale);
            }
        });

        return $result;
    }

    /** @return array<string, string> field => column letter */
    private function columns(array $header): array
    {
        $found = [];
        foreach (self::COLUMNS as $field => $titles) {
            $titles = array_map([ArabicText::class, 'normalize'], $titles);
            foreach ($header as $column => $title) {
                if (in_array(ArabicText::normalize(trim((string) $title)), $titles, true)) {
                    $found[$field] = $column;

                    break;
                }
            }
        }

        $missing = array_diff(self::REQUIRED, array_keys($found));
        if ($missing) {
            $expected = implode(', ', array_map(fn (string $field) => self::COLUMNS[$field][0], $missing));
            throw new \RuntimeException("The header row has no column for: {$expected}. Aborting so bad data isn't imported.");
        }

        return $found;
    }

    /**
     * The city in the city column, else the governorate column ("بيت لحم"
     * when the centre is cut short to "بيت"), else a city the governorate's
     * name contains ("رام الله" in "رام الله والبيرة").
     *
     * @param array<string, int> $cities id by name
     */
    private function cityId(array $cities, string $city, string $governorate): ?int
    {
        $byName = [];
        foreach ($cities as $name => $id) {
            $byName[ArabicText::normalize($name)] = (int) $id;
        }

        foreach ([$city, $governorate] as $candidate) {
            if (isset($byName[ArabicText::normalize($candidate)])) {
                return $byName[ArabicText::normalize($candidate)];
            }
        }
        foreach ($cities as $name => $id) {
            if ($governorate !== '' && ArabicText::containsPhrase($governorate, $name)) {
                return (int) $id;
            }
        }

        return null;
    }
}
