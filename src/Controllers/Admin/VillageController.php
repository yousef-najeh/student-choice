<?php

namespace App\Controllers\Admin;

use App\Catalog\NextStepCatalog;
use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Repositories\CampusRepository;

/**
 * Villages around a city, used by the transport estimate. A village's fare to
 * its city comes from its distance level, or from `custom_price` when set.
 */
final class VillageController
{
    public function index(Request $request): array
    {
        $page = Paginator::query($request, 'SELECT * FROM `villages`', [], '`city_id`, `name`');
        $page->items = CampusRepository::withCity($page->items);

        return $page->map([self::class, 'present'])->toArray();
    }

    public function store(Request $request): Response
    {
        $data = $this->validate($request, null);
        $id = DB::insert('villages', $data);

        return Response::json($this->find($id), 201);
    }

    public function update(Request $request, int $id): array
    {
        $village = DB::findOrFail('villages', $id);
        if ($data = $this->validate($request, $village)) {
            DB::update('villages', $id, $data);
        }

        return $this->find($id);
    }

    public function destroy(Request $request, int $id): Response
    {
        DB::findOrFail('villages', $id);
        DB::delete('villages', $id);

        return Response::noContent();
    }

    /** A village row with its city, plus `price`: the fare actually charged. */
    public static function present(array $village): array
    {
        $village['custom_price'] = to_float($village['custom_price']);
        $village['price'] = NextStepCatalog::villagePrice($village);

        return serialize_row($village);
    }

    private function find(int $id): array
    {
        return self::present(CampusRepository::withCity([DB::find('villages', $id)])[0]);
    }

    private function validate(Request $request, ?array $existing): array
    {
        $presence = $request->requiredOnCreate();

        $data = Validator::validate($request->all(), [
            'city_id' => [$presence, 'exists:cities,id'],
            'name' => [$presence, 'string', 'max:255'],
            'distance' => [$presence, 'in:close,medium,far'],
            'custom_price' => ['nullable', 'numeric', 'min:0', 'max:9999'],
        ]);
        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        // A village name is unique within its city.
        $taken = DB::value(
            'SELECT COUNT(*) FROM `villages` WHERE `city_id` = ? AND `name` = ? AND `id` <> ?',
            [$data['city_id'] ?? $existing['city_id'], $data['name'] ?? $existing['name'], $existing['id'] ?? 0]
        );
        if ($taken > 0) {
            throw new ValidationException(['name' => ['This city already has a village with that name.']]);
        }

        return $data;
    }
}
