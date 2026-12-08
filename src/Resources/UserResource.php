<?php

namespace App\Resources;

/**
 * JSON shape of a user, from a row loaded by UserRepository. The 'profile'
 * key is left out for accounts without a student profile (admins).
 */
final class UserResource
{
    public static function make(array $user): array
    {
        $data = [
            'id' => $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'is_banned' => (bool) $user['is_banned'],
            'banned_reason' => $user['banned_reason'],
            'created_at' => iso_date($user['created_at']),
        ];

        $profile = $user['profile'] ?? null;
        if ($profile !== null) {
            $desires = json_decode($profile['desires_result'] ?? 'null', true);
            $skills = json_decode($profile['skills_result'] ?? 'null', true);

            $data['profile'] = [
                // The student's latest optional test results; null = not taken yet.
                'desires_result' => is_array($desires) ? $desires : null,
                // skills_result: the top skill codes; skills_percents: every skill's percentage.
                // (Rows saved before percentages were kept hold just the list of top codes.)
                'skills_result' => is_array($skills) ? array_values($skills['top'] ?? (array_is_list($skills) ? $skills : [])) : null,
                'skills_percents' => is_array($skills) && is_array($skills['percents'] ?? null) ? $skills['percents'] : null,
                'scholarships' => array_map(fn (array $s) => [
                    'id' => $s['id'],
                    'name' => $s['name'],
                    'discount_percentage' => to_float($s['discount_percentage']),
                ], $profile['scholarships']),
            ];
        }

        return $data;
    }
}
