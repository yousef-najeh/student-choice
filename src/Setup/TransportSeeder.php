<?php

namespace App\Setup;

use App\Core\DB;

/**
 * Loads the city-to-city fares from database/transport-seed.json while the
 * table is empty, so re-running setup never brings back a fare the admin
 * deleted or changes one they edited. Villages come from the catalog import
 * (database/villages.xlsx).
 */
final class TransportSeeder
{
    /** @param callable(string): void $log */
    public function run(callable $log): void
    {
        if ((int) DB::value('SELECT COUNT(*) FROM `city_routes`') > 0) {
            $log('  City fares: already there (left unchanged).');

            return;
        }

        $seed = json_decode(file_get_contents(BASE_PATH . '/database/transport-seed.json'), true, 512, JSON_THROW_ON_ERROR);
        $cityIds = array_column(DB::select('SELECT `id`, `name` FROM `cities` ORDER BY `id` DESC'), 'id', 'name');

        $added = DB::transaction(function () use ($seed, $cityIds) {
            $added = 0;
            foreach ($seed['routes'] as [$from, $to, $price]) {
                if (! isset($cityIds[$from], $cityIds[$to])) {
                    continue;
                }
                DB::insert('city_routes', [
                    'city_a_id' => min($cityIds[$from], $cityIds[$to]),
                    'city_b_id' => max($cityIds[$from], $cityIds[$to]),
                    'price' => $price,
                ]);
                $added++;
            }

            return $added;
        });
        $log("  City fares: $added added.");
    }
}
