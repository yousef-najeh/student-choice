<?php

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Resources\ScholarshipResource;

final class ScholarshipController
{
    /** Includes which students hold each scholarship (private to admins). */
    public function index(Request $request): array
    {
        $page = Paginator::query($request, 'SELECT * FROM `scholarships`');
        $page->items = $this->withStudents($page->items);

        return $page->map([ScholarshipResource::class, 'make'])->toResource();
    }

    public function store(Request $request): Response
    {
        $id = DB::insert('scholarships', $this->validate($request));

        return Response::json(['data' => ScholarshipResource::make(DB::find('scholarships', $id))], 201);
    }

    public function update(Request $request, int $id): array
    {
        DB::findOrFail('scholarships', $id);
        if ($data = $this->validate($request)) {
            DB::update('scholarships', $id, $data);
        }

        return ['data' => ScholarshipResource::make(DB::find('scholarships', $id))];
    }

    public function destroy(Request $request, int $id): Response
    {
        DB::findOrFail('scholarships', $id);
        DB::delete('scholarships', $id);

        return Response::noContent();
    }

    private function validate(Request $request): array
    {
        return Validator::validate($request->all(), [
            'name' => [$request->requiredOnCreate(), 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'discount_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'eligibility_notes' => ['nullable', 'string'],
        ]);
    }

    /** Adds 'students' => [{id: user id, name}] to each scholarship. */
    private function withStudents(array $scholarships): array
    {
        if (! $scholarships) {
            return [];
        }

        $ids = array_column($scholarships, 'id');
        $holders = DB::select(
            'SELECT `ss`.`scholarship_id`, `sp`.`user_id` AS `id`, `u`.`name` FROM `student_scholarships` `ss`
             JOIN `student_profiles` `sp` ON `sp`.`id` = `ss`.`student_profile_id`
             LEFT JOIN `users` `u` ON `u`.`id` = `sp`.`user_id`
             WHERE `ss`.`scholarship_id` IN (' . DB::placeholders($ids) . ') ORDER BY `ss`.`id`',
            $ids
        );

        foreach ($scholarships as &$scholarship) {
            $scholarship['students'] = [];
            foreach ($holders as $holder) {
                if ($holder['scholarship_id'] == $scholarship['id']) {
                    $scholarship['students'][] = ['id' => $holder['id'], 'name' => $holder['name']];
                }
            }
        }
        unset($scholarship);

        return $scholarships;
    }
}
