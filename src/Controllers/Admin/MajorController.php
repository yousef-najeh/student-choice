<?php

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\MajorRepository;
use App\Resources\MajorResource;

final class MajorController
{
    /** Validated fields stored as JSON arrays. */
    private const LIST_COLUMNS = ['careers', 'interests', 'desires', 'skills'];

    /** Validated fields that are pivot id lists, not columns of majors. */
    private const PIVOTS = ['tawjihi_branch_ids', 'institution_ids'];

    public function index(Request $request): array
    {
        $page = Paginator::query($request, 'SELECT * FROM `majors`');
        $page->items = MajorRepository::withRelations($page->items);

        return $page->map([MajorResource::class, 'make'])->toResource();
    }

    public function store(Request $request): Response
    {
        $data = $this->validate($request);

        $id = DB::transaction(function () use ($data) {
            $id = DB::insert('majors', $this->columns($data));
            $this->syncPivots($id, $data);

            return $id;
        });

        return Response::json(['data' => MajorResource::make(MajorRepository::findOrFail($id))], 201);
    }

    public function update(Request $request, int $id): array
    {
        DB::findOrFail('majors', $id);
        $data = $this->validate($request);

        DB::transaction(function () use ($id, $data) {
            if ($columns = $this->columns($data)) {
                DB::update('majors', $id, $columns);
            }
            $this->syncPivots($id, $data);
        });

        return ['data' => MajorResource::make(MajorRepository::findOrFail($id))];
    }

    public function destroy(Request $request, int $id): Response
    {
        DB::findOrFail('majors', $id);
        DB::delete('majors', $id);

        return Response::noContent();
    }

    private function validate(Request $request): array
    {
        $interests = implode(',', array_column(config('nextstep.interests'), 'id'));
        $desires = implode(',', array_column(config('nextstep.desires'), 'id'));
        $skills = implode(',', array_column(config('nextstep.skills'), 'id'));

        return Validator::validate($request->all(), [
            'name' => [$request->requiredOnCreate(), 'string', 'max:255'],
            'field_of_study_id' => ['nullable', 'exists:fields_of_study,id'],
            'degree_level_id' => ['nullable', 'exists:degree_levels,id'],
            'icon' => ['nullable', 'string', 'max:16'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'study_duration_text' => ['nullable', 'string', 'max:255'],
            'min_gpa_to_apply' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'cost_level' => ['nullable', 'in:low,medium,high'],
            'careers' => ['sometimes', 'array'],
            'careers.*' => ['string', 'max:255'],
            'interests' => ['sometimes', 'array'],
            'interests.*' => ["in:$interests"],
            'desires' => ['sometimes', 'array'],
            'desires.*' => ["in:$desires"],
            'skills' => ['sometimes', 'array'],
            'skills.*' => ["in:$skills"],
            'tawjihi_branch_ids' => ['sometimes', 'array'],
            'tawjihi_branch_ids.*' => ['integer', 'exists:tawjihi_branches,id'],
            'institution_ids' => ['sometimes', 'array'],
            'institution_ids.*' => ['integer', 'exists:institutions,id'],
        ]);
    }

    /** The validated fields that are columns of majors, with lists JSON-encoded. */
    private function columns(array $data): array
    {
        $columns = array_diff_key($data, array_flip(self::PIVOTS));
        foreach (self::LIST_COLUMNS as $column) {
            if (array_key_exists($column, $columns)) {
                $columns[$column] = json_encode(array_values($columns[$column]), JSON_UNESCAPED_UNICODE);
            }
        }

        return $columns;
    }

    private function syncPivots(int $majorId, array $data): void
    {
        if (array_key_exists('tawjihi_branch_ids', $data)) {
            MajorRepository::syncTawjihiBranches($majorId, $data['tawjihi_branch_ids']);
        }
        if (array_key_exists('institution_ids', $data)) {
            MajorRepository::syncInstitutions($majorId, $data['institution_ids']);
        }
    }
}
