<?php

namespace App\Catalog;

use App\Core\DB;
use App\Repositories\MajorRepository;

/**
 * The catalog in the exact shape NextStep's frontend was written against
 * (the UNIVERSITIES / MAJORS / STREAMS constants of its original data.js),
 * built from the database. Served as /js/data.js, so NextStep's own scripts
 * (catalog.js, assess.js, app.js) work on live data unchanged.
 *
 * Missing values get the neutral defaults below, because NextStep's code
 * prints and scores every field and expects it to be there.
 */
final class NextStepCatalog
{
    private const DEFAULT_ICON = '🎓';
    private const DEFAULT_CATEGORY = 'أخرى';
    // Unknown cost counts as medium, the same default the assessment uses for "finance".
    private const DEFAULT_COST = 'medium';

    /**
     * [{id, label}] for every tawjihi branch. The id is NextStep's code where
     * the branch has one ("scientific"), or its row id for branches added
     * later (by an admin or the Excel import).
     */
    public static function streams(): array
    {
        return array_map(
            fn (array $b) => ['id' => self::streamId($b), 'label' => $b['name']],
            DB::select('SELECT `id`, `code`, `name` FROM `tawjihi_branches` ORDER BY `id`')
        );
    }

    public static function streamId(array $branch): string
    {
        return $branch['code'] ?? (string) $branch['id'];
    }

    /**
     * NextStep's cities (config/nextstep.php) in their original order, then any
     * other city a university, campus or village is in (e.g. from the Excel import).
     */
    public static function cities(): array
    {
        $extra = array_column(DB::select(
            'SELECT DISTINCT `c`.`name` FROM `cities` `c`
             WHERE `c`.`id` IN (SELECT `city_id` FROM `institutions` WHERE `city_id` IS NOT NULL)
                OR `c`.`id` IN (SELECT `city_id` FROM `campuses`)
                OR `c`.`id` IN (SELECT `city_id` FROM `villages`)
             ORDER BY `c`.`name`'
        ), 'name');

        return array_values(array_unique([...config('nextstep.cities'), ...$extra]));
    }

    /**
     * [{name, city, price}] for every village, where price is the one-way fare
     * to its city: the admin's custom price, or its distance level's price.
     */
    public static function villages(): array
    {
        $rows = DB::select(
            'SELECT `v`.`name`, `v`.`distance`, `v`.`custom_price`, `c`.`name` AS `city`
             FROM `villages` `v` JOIN `cities` `c` ON `c`.`id` = `v`.`city_id`
             ORDER BY `v`.`name`'
        );

        return array_map(fn (array $v) => ['name' => $v['name'], 'city' => $v['city'], 'price' => self::villagePrice($v)], $rows);
    }

    /** @param array $village a `villages` row */
    public static function villagePrice(array $village): float
    {
        return to_float($village['custom_price']) ?? (float) config('nextstep.transport.village_prices')[$village['distance']];
    }

    /**
     * One-way fares between cities as {"cityA|cityB": price}. A pair appears
     * once; the fare is the same in both directions.
     */
    public static function cityRoutes(): array
    {
        $rows = DB::select(
            'SELECT `a`.`name` AS `a`, `b`.`name` AS `b`, `r`.`price`
             FROM `city_routes` `r`
             JOIN `cities` `a` ON `a`.`id` = `r`.`city_a_id`
             JOIN `cities` `b` ON `b`.`id` = `r`.`city_b_id`'
        );

        $routes = [];
        foreach ($rows as $row) {
            $routes[$row['a'] . '|' . $row['b']] = (float) $row['price'];
        }

        return $routes;
    }

    public static function universities(): array
    {
        $institutions = DB::select('SELECT * FROM `institutions` ORDER BY `id`');
        $cities = DB::findMany('cities', array_column($institutions, 'city_id'));

        return array_map(fn (array $i) => [
            'id' => $i['id'],
            'name' => $i['name'],
            'city' => pick($cities, $i['city_id'])['name'] ?? '',
            'region' => $i['area'],
            'founded' => $i['founded'],
            'type' => $i['institution_type'] ?? '',
            'website' => $i['official_website'] ?? '',
            'summary' => $i['summary'] ?? '',
            'strengths' => json_list($i['strengths']),
        ], $institutions);
    }

    public static function majors(): array
    {
        $allStreams = array_column(self::streams(), 'id');

        return array_map(fn (array $m) => self::major($m, $allStreams), MajorRepository::all());
    }

    /** @param array $major a row from MajorRepository::withRelations */
    public static function major(array $major, ?array $allStreams = null): array
    {
        $allStreams ??= array_column(self::streams(), 'id');

        // No recorded branch restriction means open to every branch.
        $streams = array_map([self::class, 'streamId'], $major['tawjihi_branches']);

        // Bachelor's is the default; label anything else so a diploma and a
        // bachelor's with the same name can be told apart.
        $degree = $major['degree_level']['name'] ?? null;
        $name = $degree && $degree !== 'بكالوريوس' ? "{$major['name']} ({$degree})" : $major['name'];

        return [
            'id' => $major['id'],
            'name' => $name,
            'category' => $major['field_of_study']['name'] ?? self::DEFAULT_CATEGORY,
            'icon' => $major['icon'] ?? self::DEFAULT_ICON,
            'duration' => $major['study_duration_text'] ?? '',
            'minGpa' => to_float($major['min_gpa_to_apply']) ?? 0,
            'cost' => $major['cost_level'] ?? self::DEFAULT_COST,
            'streams' => $streams ?: $allStreams,
            'desires' => $major['desires'],
            'skills' => $major['skills'],
            'universities' => array_column($major['offerings'], 'institution_id'),
            'careers' => $major['careers'],
            'summary' => $major['summary'] ?? '',
            // Not in NextStep's original data.js: per-university details where
            // known (the Excel import has them), shown in the majors page popup.
            'offerings' => array_map(fn (array $o) => [
                'university' => $o['institution_id'],
                'price' => to_float($o['credit_hour_price']),
                'currency' => $o['price_currency'],
                'hours' => $o['credit_hours'],
                'admissionAverage' => to_float($o['admission_average']),
                'link' => $o['admission_link'],
            ], $major['offerings']),
        ];
    }
}
