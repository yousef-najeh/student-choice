<?php

namespace App\Resources;

/**
 * JSON shape of a major for the admin panel: every editable field, plus its
 * offerings (where it's taught, with each university's details). Built from
 * a row loaded by MajorRepository::withRelations.
 */
final class MajorResource
{
    public static function make(array $major): array
    {
        return [
            'id' => $major['id'],
            'name' => $major['name'],
            'field_of_study_id' => $major['field_of_study_id'],
            'field_of_study' => $major['field_of_study']['name'] ?? null,
            'degree_level_id' => $major['degree_level_id'],
            'degree_level' => $major['degree_level']['name'] ?? null,
            'icon' => $major['icon'],
            'summary' => $major['summary'],
            'study_duration_text' => $major['study_duration_text'],
            'min_gpa_to_apply' => to_float($major['min_gpa_to_apply']),
            'cost_level' => $major['cost_level'],
            'careers' => $major['careers'],
            'interests' => $major['interests'],
            'desires' => $major['desires'],
            'skills' => $major['skills'],
            'tawjihi_branch_ids' => array_column($major['tawjihi_branches'], 'id'),
            'tawjihi_branches' => array_column($major['tawjihi_branches'], 'name'),
            'offerings' => array_map(fn (array $o) => [
                'institution_id' => $o['institution_id'],
                'institution' => $o['institution']['name'] ?? null,
                'faculty' => $o['faculty']['name'] ?? null,
                'credit_hour_price' => to_float($o['credit_hour_price']),
                'price_currency' => $o['price_currency'],
                'credit_hours' => $o['credit_hours'],
                'admission_average' => to_float($o['admission_average']),
                'admission_link' => $o['admission_link'],
            ], $major['offerings']),
        ];
    }
}
