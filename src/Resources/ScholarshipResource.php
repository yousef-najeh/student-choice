<?php

namespace App\Resources;

/**
 * JSON shape of a scholarship. 'students' (who holds it) is private: it's only
 * included when the row has a 'students' key, which only the admin list adds.
 */
final class ScholarshipResource
{
    public static function make(array $scholarship): array
    {
        $data = [
            'id' => $scholarship['id'],
            'name' => $scholarship['name'],
            'description' => $scholarship['description'],
            'discount_percentage' => to_float($scholarship['discount_percentage']),
            'eligibility_notes' => $scholarship['eligibility_notes'],
        ];

        if (array_key_exists('students', $scholarship)) {
            $data['students'] = $scholarship['students'];
        }

        return $data;
    }
}
