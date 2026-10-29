<?php

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\CampusRepository;

/**
 * Universities and colleges. Besides the basics, each has the fields
 * NextStep's universities page shows: area (West Bank / Gaza filter), city,
 * founding year, a summary, and a list of strengths.
 */
final class InstitutionController
{
    public function index(Request $request): array
    {
        $page = Paginator::query($request, 'SELECT * FROM `institutions`');
        $page->items = $this->withCampusesAndFaculties($page->items);

        return $page->map([$this, 'present'])->toArray();
    }

    public function show(Request $request, int $id): array
    {
        return $this->present($this->withCampusesAndFaculties([DB::findOrFail('institutions', $id)])[0]);
    }

    public function store(Request $request): Response
    {
        $id = DB::insert('institutions', $this->validate($request));

        return Response::json($this->present(DB::find('institutions', $id)), 201);
    }

    public function update(Request $request, int $id): array
    {
        DB::findOrFail('institutions', $id);
        if ($data = $this->validate($request)) {
            DB::update('institutions', $id, $data);
        }

        return $this->present(DB::find('institutions', $id));
    }

    /** Also removes its campuses, faculties, and offerings (ON DELETE CASCADE); the majors themselves stay. */
    public function destroy(Request $request, int $id): Response
    {
        DB::findOrFail('institutions', $id);
        DB::delete('institutions', $id);

        return Response::noContent();
    }

    /** A row as JSON: timestamps in ISO-8601, strengths as a list. */
    public function present(array $institution): array
    {
        $institution['strengths'] = json_list($institution['strengths']);

        return serialize_row($institution);
    }

    private function validate(Request $request): array
    {
        $data = Validator::validate($request->all(), [
            'name' => [$request->requiredOnCreate(), 'string', 'max:255'],
            'institution_type' => ['nullable', 'string', 'max:255'],
            'official_website' => ['nullable', 'string', 'max:255'],
            'area' => ['nullable', 'in:westbank,gaza'],
            'city_id' => ['nullable', 'exists:cities,id'],
            'founded' => ['nullable', 'integer', 'min:1800', 'max:2100'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'strengths' => ['sometimes', 'array'],
            'strengths.*' => ['string', 'max:255'],
        ]);

        if (array_key_exists('strengths', $data)) {
            $data['strengths'] = json_encode(array_values($data['strengths']), JSON_UNESCAPED_UNICODE);
        }

        return $data;
    }

    /** Adds 'campuses' (each with city and region) and 'faculties' to each institution. */
    private function withCampusesAndFaculties(array $institutions): array
    {
        if (! $institutions) {
            return [];
        }

        $ids = array_column($institutions, 'id');
        $in = DB::placeholders($ids);
        $campuses = CampusRepository::withCity(DB::select("SELECT * FROM `campuses` WHERE `institution_id` IN ($in) ORDER BY `id`", $ids));
        $faculties = DB::select("SELECT * FROM `faculties` WHERE `institution_id` IN ($in) ORDER BY `id`", $ids);

        foreach ($institutions as &$institution) {
            $institution['campuses'] = array_values(array_filter($campuses, fn ($c) => $c['institution_id'] == $institution['id']));
            $institution['faculties'] = array_values(array_filter($faculties, fn ($f) => $f['institution_id'] == $institution['id']));
        }
        unset($institution);

        return $institutions;
    }
}
