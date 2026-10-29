<?php

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\UserRepository;
use App\Resources\UserResource;

/**
 * Admin management of student accounts. Every action looks the user up with
 * UserRepository::findStudentOrFail, so an admin can't edit, ban or delete
 * another admin account by guessing its id.
 */
final class StudentController
{
    public function index(Request $request): array
    {
        $page = Paginator::query($request, "SELECT * FROM `users` WHERE `role` = 'student'");
        $page->items = UserRepository::withProfiles($page->items);

        return $page->map([UserResource::class, 'make'])->toResource();
    }

    public function show(Request $request, int $id): array
    {
        return ['data' => UserResource::make(UserRepository::findStudentOrFail($id))];
    }

    public function store(Request $request): Response
    {
        $data = $this->validate($request, null);

        $userId = DB::transaction(function () use ($data) {
            $userId = DB::insert('users', [
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Auth::hashPassword($data['password']),
                'role' => 'student',
            ]);
            $profileId = DB::insert('student_profiles', ['user_id' => $userId]);
            $this->syncPivots($profileId, $data);

            return $userId;
        });

        return Response::json(['data' => UserResource::make(UserRepository::findOrFail($userId))], 201);
    }

    public function update(Request $request, int $id): array
    {
        $student = UserRepository::findStudentOrFail($id);
        $data = $this->validate($request, $id);

        DB::transaction(function () use ($student, $data, $request) {
            $userFields = array_intersect_key($data, array_flip(['name', 'email']));
            if ($request->filled('password')) {
                $userFields['password'] = Auth::hashPassword($data['password']);
            }
            if ($userFields) {
                DB::update('users', $student['id'], $userFields);
            }

            $profileId = $student['profile']['id'] ?? DB::insert('student_profiles', ['user_id' => $student['id']]);
            $this->syncPivots($profileId, $data);
        });

        return ['data' => UserResource::make(UserRepository::findOrFail($id))];
    }

    /** The profile and its links go with the user (ON DELETE CASCADE). */
    public function destroy(Request $request, int $id): Response
    {
        UserRepository::findStudentOrFail($id);

        DB::transaction(function () use ($id) {
            Auth::deleteTokensFor($id);
            DB::delete('users', $id);
        });

        return Response::noContent();
    }

    /** Ban and log the student out of every session at once. */
    public function ban(Request $request, int $id): array
    {
        UserRepository::findStudentOrFail($id);
        $data = Validator::validate($request->all(), [
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        DB::update('users', $id, [
            'is_banned' => 1,
            'banned_reason' => $data['reason'] ?? null,
            'banned_at' => DB::now(),
        ]);
        Auth::deleteTokensFor($id);

        return ['data' => UserResource::make(UserRepository::findOrFail($id))];
    }

    public function unban(Request $request, int $id): array
    {
        UserRepository::findStudentOrFail($id);

        DB::update('users', $id, [
            'is_banned' => 0,
            'banned_reason' => null,
            'banned_at' => null,
        ]);

        return ['data' => UserResource::make(UserRepository::findOrFail($id))];
    }

    /** @param int|null $studentId null when creating */
    private function validate(Request $request, ?int $studentId): array
    {
        $presence = $request->requiredOnCreate();

        return Validator::validate($request->all(), [
            'name' => [$presence, 'string', 'max:255'],
            'email' => [$presence, 'email', 'max:255', 'unique:users,email,' . $studentId],
            'password' => [$presence, 'string', 'min:8'],
            'scholarship_ids' => ['sometimes', 'array'],
            'scholarship_ids.*' => ['integer', 'exists:scholarships,id'],
        ]);
    }

    private function syncPivots(int $profileId, array $data): void
    {
        if (array_key_exists('scholarship_ids', $data)) {
            UserRepository::syncScholarships($profileId, $data['scholarship_ids']);
        }
    }
}
