<?php

namespace App\Import;

use App\Core\DB;

/**
 * Imports villages from a spreadsheet with four columns and a header row:
 *
 *   A القرية   B المدينة   C المسافة (قريبة / متوسطة / بعيدة)   D السعر (optional)
 *
 * A village is recognised by its city and name, so importing the same file
 * again updates its distance and price instead of adding it twice. An empty
 * price cell means "use the distance level's price".
 *
 * Rows that can't be imported (a city that doesn't exist, or a distance that
 * isn't one of the three words) are skipped and returned, not guessed at:
 * cities are never created here.
 */
final class VillageImporter
{
    public const EXPECTED_HEADER = ['A' => 'القرية', 'B' => 'المدينة', 'C' => 'المسافة', 'D' => 'السعر'];

    private const DISTANCES = [
        'قريبة' => 'close', 'قريب' => 'close',
        'متوسطة' => 'medium', 'متوسط' => 'medium',
        'بعيدة' => 'far', 'بعيد' => 'far',
    ];

    /**
     * @return array{added: int, updated: int, skipped: string[]} skipped holds one message per row
     */
    public function import(string $path): array
    {
        $rows = (new XlsxReader($path))->rows();

        $header = array_shift($rows) ?? [];
        foreach (self::EXPECTED_HEADER as $col => $expected) {
            $found = trim((string) ($header[$col] ?? ''));
            if ($found !== $expected) {
                throw new \RuntimeException("Unexpected header in column {$col}: expected \"{$expected}\", found \"{$found}\". Aborting so bad data isn't imported.");
            }
        }

        // The lowest id wins if two regions have a city with the same name.
        $cityIds = array_column(DB::select('SELECT `id`, `name` FROM `cities` ORDER BY `id` DESC'), 'id', 'name');
        $result = ['added' => 0, 'updated' => 0, 'skipped' => []];

        foreach ($rows as $index => $row) {
            $name = trim((string) ($row['A'] ?? ''));
            if ($name === '') {
                continue;
            }
            $line = $index + 2; // sheet row number: the header is row 1
            $city = trim((string) ($row['B'] ?? ''));
            $distanceText = trim((string) ($row['C'] ?? ''));
            $priceText = trim((string) ($row['D'] ?? ''));

            if (! isset($cityIds[$city])) {
                $result['skipped'][] = "Row {$line} ({$name}): city \"{$city}\" doesn't exist.";

                continue;
            }
            if (! isset(self::DISTANCES[$distanceText])) {
                $result['skipped'][] = "Row {$line} ({$name}): distance \"{$distanceText}\" isn't قريبة, متوسطة or بعيدة.";

                continue;
            }
            if ($priceText !== '' && (! is_numeric($priceText) || $priceText < 0)) {
                $result['skipped'][] = "Row {$line} ({$name}): price \"{$priceText}\" isn't a number.";

                continue;
            }

            $values = ['distance' => self::DISTANCES[$distanceText], 'custom_price' => $priceText === '' ? null : (float) $priceText];
            $id = DB::value('SELECT `id` FROM `villages` WHERE `city_id` = ? AND `name` = ?', [$cityIds[$city], $name]);
            if ($id) {
                DB::update('villages', (int) $id, $values);
                $result['updated']++;
            } else {
                DB::insert('villages', ['city_id' => $cityIds[$city], 'name' => $name] + $values);
                $result['added']++;
            }
        }

        return $result;
    }
}
