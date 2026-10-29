<?php

namespace App\Controllers\Lookup;

use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

/**
 * Shared CRUD for the small "lookup" tables (regions, degree levels, fields of
 * study, tawjihi branches). index() is public (dropdown data for the pages);
 * store/update/destroy are only routed behind admin middleware.
 * CityController overrides a few methods to also handle region_id.
 */
abstract class LookupController
{
    /** The table this controller manages. */
    protected string $table;

    /** The full list, unpaginated, as a plain array of {id, name}. */
    public function index(Request $request): array
    {
        return DB::select("SELECT `id`, `name` FROM `{$this->table}` ORDER BY `name`");
    }

    public function store(Request $request): Response
    {
        $data = Validator::validate($request->all(), [
            'name' => ['required', 'string', 'max:255', "unique:{$this->table},name"],
        ]);

        $id = DB::insert($this->table, $data);

        return Response::json(serialize_row(DB::find($this->table, $id)), 201);
    }

    public function update(Request $request, int $id): array
    {
        DB::findOrFail($this->table, $id);
        $data = Validator::validate($request->all(), [
            'name' => ['sometimes', 'string', 'max:255', "unique:{$this->table},name,$id"],
        ]);

        if ($data) {
            DB::update($this->table, $id, $data);
        }

        return serialize_row(DB::find($this->table, $id));
    }

    public function destroy(Request $request, int $id): Response
    {
        DB::findOrFail($this->table, $id);
        DB::delete($this->table, $id);

        return Response::noContent();
    }
}
