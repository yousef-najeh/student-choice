<?php

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\CampusRepository;

final class CampusController
{
    public function index(Request $request): array
    {
        $page = Paginator::query($request, 'SELECT * FROM `campuses`');
        $page->items = CampusRepository::withCity(CampusRepository::withInstitution($page->items));

        return $page->map('serialize_row')->toArray();
    }

    public function store(Request $request): Response
    {
        $id = DB::insert('campuses', $this->validate($request));

        return Response::json(serialize_row(DB::find('campuses', $id)), 201);
    }

    public function update(Request $request, int $id): array
    {
        DB::findOrFail('campuses', $id);
        if ($data = $this->validate($request)) {
            DB::update('campuses', $id, $data);
        }

        return serialize_row(DB::find('campuses', $id));
    }

    public function destroy(Request $request, int $id): Response
    {
        DB::findOrFail('campuses', $id);
        DB::delete('campuses', $id);

        return Response::noContent();
    }

    private function validate(Request $request): array
    {
        $presence = $request->requiredOnCreate();

        return Validator::validate($request->all(), [
            'institution_id' => [$presence, 'exists:institutions,id'],
            'city_id' => [$presence, 'exists:cities,id'],
            'name' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
