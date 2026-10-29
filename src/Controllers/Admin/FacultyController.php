<?php

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\CampusRepository;

final class FacultyController
{
    public function index(Request $request): array
    {
        $page = Paginator::query($request, 'SELECT * FROM `faculties`');
        $page->items = CampusRepository::withInstitution($page->items);

        return $page->map('serialize_row')->toArray();
    }

    public function store(Request $request): Response
    {
        $id = DB::insert('faculties', $this->validate($request));

        return Response::json(serialize_row(DB::find('faculties', $id)), 201);
    }

    public function update(Request $request, int $id): array
    {
        DB::findOrFail('faculties', $id);
        if ($data = $this->validate($request)) {
            DB::update('faculties', $id, $data);
        }

        return serialize_row(DB::find('faculties', $id));
    }

    public function destroy(Request $request, int $id): Response
    {
        DB::findOrFail('faculties', $id);
        DB::delete('faculties', $id);

        return Response::noContent();
    }

    private function validate(Request $request): array
    {
        $presence = $request->requiredOnCreate();

        return Validator::validate($request->all(), [
            'institution_id' => [$presence, 'exists:institutions,id'],
            'name' => [$presence, 'string', 'max:255'],
        ]);
    }
}
