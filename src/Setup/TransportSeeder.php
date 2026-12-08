<?php

namespace App\Setup;

use App\Core\DB;

/**
 * Loads the mock villages and city-to-city fares from
 * database/transport-seed.json.
 *
 * Each table is only filled while it's empty, so re-running setup never
 * brings back a row the admin deleted or changes one they edited.
 */
final class TransportSeeder
{
    /** @param callable(string): void $log */
    public function run(callable $log): void
    {
        $seed = json_decode(file_get_contents(BASE_PATH . '/database/transport-seed.json'), true, 512, JSON_THROW_ON_ERROR);
        $cityIds = array_column(DB::select('SELECT `id`, `name` FROM `cities` ORDER BY `id` DESC'), 'id', 'name');

        DB::transaction(function () use ($seed, $cityIds, $log) {
            if ($this->isEmpty('villages')) {
                $added = 0;
                foreach ($seed['villages'] as $city => $villages) {
                    foreach (isset($cityIds[$city]) ? $villages : [] as [$name, $distance]) {
                        DB::insert('villages', ['city_id' => $cityIds[$city], 'name' => $name, 'distance' => $distance]);
                        $added++;
                    }
                }
                $log("  Villages: $added mock villages added.");
            } else {
                $log('  Villages: already there (left unchanged).');
            }

            if ($this->isEmpty('city_routes')) {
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
                $log("  City fares: $added mock fares added.");
            } else {
                $log('  City fares: already there (left unchanged).');
            }
        });
    }

    private function isEmpty(string $table): bool
    {
        return (int) DB::value("SELECT COUNT(*) FROM `$table`") === 0;
    }
}
