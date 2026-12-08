<?php

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Core\Validator;

/**
 * One-way fares between two cities, used by the transport estimate. A fare
 * applies in both directions, so each pair of cities exists once: it's stored
 * with the smaller city id first, whichever order it was sent in.
 */
final class CityRouteController
{
    public function index(Request $request): array
    {
        $page = Paginator::query($request, 'SELECT * FROM `city_routes`', [], '`city_a_id`, `city_b_id`');
        $page->items = self::present($page->items);

        return $page->toArray();
    }

    public function store(Request $request): Response
    {
        $id = DB::insert('city_routes', $this->validate($request, null));

        return Response::json(self::present([DB::find('city_routes', $id)])[0], 201);
    }

    public function update(Request $request, int $id): array
    {
        $route = DB::findOrFail('city_routes', $id);
        DB::update('city_routes', $id, $this->validate($request, $route));

        return self::present([DB::find('city_routes', $id)])[0];
    }

    public function destroy(Request $request, int $id): Response
    {
        DB::findOrFail('city_routes', $id);
        DB::delete('city_routes', $id);

        return Response::noContent();
    }

    /** Adds `city_a` and `city_b` ({id, name}) to each route. */
    private static function present(array $routes): array
    {
        $cities = DB::findMany('cities', [...array_column($routes, 'city_a_id'), ...array_column($routes, 'city_b_id')]);
        $city = fn (int $id) => isset($cities[$id]) ? ['id' => $cities[$id]['id'], 'name' => $cities[$id]['name']] : null;

        return array_map(fn (array $route) => serialize_row([
            ...$route,
            'price' => to_float($route['price']),
            'city_a' => $city($route['city_a_id']),
            'city_b' => $city($route['city_b_id']),
        ]), $routes);
    }

    /** @return array{city_a_id: int, city_b_id: int, price: mixed} the full row to save */
    private function validate(Request $request, ?array $existing): array
    {
        $presence = $request->requiredOnCreate();

        $data = Validator::validate($request->all(), [
            'city_a_id' => [$presence, 'exists:cities,id'],
            'city_b_id' => [$presence, 'exists:cities,id'],
            'price' => [$presence, 'numeric', 'min:0', 'max:9999'],
        ]);

        $a = (int) ($data['city_a_id'] ?? $existing['city_a_id']);
        $b = (int) ($data['city_b_id'] ?? $existing['city_b_id']);
        if ($a === $b) {
            throw new ValidationException(['city_b_id' => ['Choose two different cities.']]);
        }
        [$a, $b] = [min($a, $b), max($a, $b)];

        $taken = DB::value(
            'SELECT COUNT(*) FROM `city_routes` WHERE `city_a_id` = ? AND `city_b_id` = ? AND `id` <> ?',
            [$a, $b, $existing['id'] ?? 0]
        );
        if ($taken > 0) {
            throw new ValidationException(['city_b_id' => ['A fare between these two cities already exists.']]);
        }

        return ['city_a_id' => $a, 'city_b_id' => $b, 'price' => $data['price'] ?? $existing['price']];
    }
}
