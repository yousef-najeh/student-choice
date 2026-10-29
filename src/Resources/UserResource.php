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
            $data['profile'] = [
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
