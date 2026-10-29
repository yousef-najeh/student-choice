<?php

namespace App\Repositories;

use App\Core\DB;
use App\Core\HttpException;

/**
 * Loads users together with their student profile and the scholarships
 * attached to it. Admin accounts have no profile ('profile' => null).
 */
final class UserRepository
{
    public static function find(int $id): ?array
    {
        $user = DB::find('users', $id);

        return $user ? self::withProfiles([$user])[0] : null;
    }

    public static function findOrFail(int $id): array
    {
        return self::find($id) ?? throw new HttpException(404, 'Not found.');
    }

    /** Admin student endpoints only operate on students, never on other admins. */
    public static function findStudentOrFail(int $id): array
    {
        $user = self::find($id);
        if ($user === null || $user['role'] !== 'student') {
            throw new HttpException(404, 'Student not found.');
        }

        return $user;
    }

    /**
     * Adds 'profile' to each user row: the student_profiles row plus its
     * 'scholarships' list, or null if there's no profile.
     */
    public static function withProfiles(array $users): array
    {
        if (! $users) {
            return [];
        }

        $userIds = array_column($users, 'id');
        $profiles = DB::select(
            'SELECT * FROM `student_profiles` WHERE `user_id` IN (' . DB::placeholders($userIds) . ')',
            $userIds
        );
        $profiles = array_column(self::profileRelations($profiles), null, 'user_id');

        foreach ($users as &$user) {
            $user['profile'] = $profiles[$user['id']] ?? null;
        }
        unset($user);

        return $users;
    }

    private static function profileRelations(array $profiles): array
    {
        if (! $profiles) {
            return [];
        }

        $profileIds = array_column($profiles, 'id');
        $rows = DB::select(
            'SELECT `ss`.`student_profile_id` AS `__profile_id`, `s`.* FROM `student_scholarships` `ss`
             JOIN `scholarships` `s` ON `s`.`id` = `ss`.`scholarship_id`
             WHERE `ss`.`student_profile_id` IN (' . DB::placeholders($profileIds) . ') ORDER BY `ss`.`id`',
            $profileIds
        );

        $scholarships = [];
        foreach ($rows as $row) {
            $profileId = $row['__profile_id'];
            unset($row['__profile_id']);
            $scholarships[$profileId][] = $row;
        }

        foreach ($profiles as &$profile) {
            $profile['scholarships'] = $scholarships[$profile['id']] ?? [];
        }
        unset($profile);

        return $profiles;
    }

    public static function syncScholarships(int $profileId, array $scholarshipIds): void
    {
        DB::sync('student_scholarships', 'student_profile_id', $profileId, 'scholarship_id', $scholarshipIds);
    }
}
