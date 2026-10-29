<?php

namespace App\Controllers\Lookup;

use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

/**
 * Cities belong to a region, and a city name only has to be unique within
 * its region.
 */
final class CityController extends LookupController
{
    protected string $table = 'cities';

    /** Every city with its region, as {id, region_id, name, region: {id, name}}. */
    public function index(Request $request): array
    {
        $rows = DB::select(
            'SELECT `c`.`id`, `c`.`region_id`, `c`.`name`, `r`.`name` AS `region_name`
             FROM `cities` `c` LEFT JOIN `regions` `r` ON `r`.`id` = `c`.`region_id`
             ORDER BY `c`.`name`'
        );

        return array_map(fn (array $row) => [
            'id' => $row['id'],
            'region_id' => $row['region_id'],
            'name' => $row['name'],
            'region' => $row['region_name'] === null ? null : ['id' => $row['region_id'], 'name' => $row['region_name']],
        ], $rows);
    }

    public function store(Request $request): Response
    {
        $data = Validator::validate($request->all(), [
            'region_id' => ['required', 'exists:regions,id'],
            'name' => ['required', 'string', 'max:255', self::uniqueInRegion($request->input('region_id'), null)],
        ]);

        $id = DB::insert('cities', $data);

        return Response::json(serialize_row(DB::find('cities', $id)), 201);
    }

    public function update(Request $request, int $id): array
    {
        $city = DB::findOrFail('cities', $id);
        $data = Validator::validate($request->all(), [
            'region_id' => ['sometimes', 'exists:regions,id'],
            'name' => ['sometimes', 'string', 'max:255', self::uniqueInRegion($request->input('region_id', $city['region_id']), $id)],
        ]);

        if ($data) {
            DB::update('cities', $id, $data);
        }

        return serialize_row(DB::find('cities', $id));
    }

    private static function uniqueInRegion(mixed $regionId, ?int $ignoreId): \Closure
    {
        return function (string $attribute, mixed $value) use ($regionId, $ignoreId): ?string {
            $taken = DB::value(
                'SELECT COUNT(*) FROM `cities` WHERE `name` = ? AND `region_id` <=> ? AND `id` <> ?',
                [$value, $regionId, $ignoreId ?? 0]
            );

            return $taken > 0 ? 'The name has already been taken.' : null;
        };
    }
}
