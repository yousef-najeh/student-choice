<?php

namespace App\Repositories;

use App\Core\DB;
use App\Core\HttpException;

/**
 * Loads majors together with their field of study (NextStep's category),
 * degree level, accepted tawjihi branches, and offerings (the universities
 * that teach them, with each university's details). Each relation is
 * fetched with a single IN (...) query for the whole batch.
 */
final class MajorRepository
{
    public static function all(): array
    {
        return self::withRelations(DB::select('SELECT * FROM `majors` ORDER BY `id`'));
    }

    public static function findOrFail(int $id): array
    {
        $major = DB::find('majors', $id) ?? throw new HttpException(404, 'Major not found.');

        return self::withRelations([$major])[0];
    }

    /**
     * Decodes the JSON list columns (careers, interests, desires, skills) and adds
     * 'field_of_study', 'degree_level' (row or null), 'tawjihi_branches' and
     * 'offerings' (each with 'institution' and 'faculty') to each major row.
     */
    public static function withRelations(array $majors): array
    {
        if (! $majors) {
            return [];
        }

        $fields = DB::findMany('fields_of_study', array_column($majors, 'field_of_study_id'));
        $degreeLevels = DB::findMany('degree_levels', array_column($majors, 'degree_level_id'));

        $majorIds = array_column($majors, 'id');
        $branchesByMajor = self::branchesFor($majorIds);
        $offeringsByMajor = self::offeringsFor($majorIds);

        foreach ($majors as &$major) {
            foreach (['careers', 'interests', 'desires', 'skills'] as $column) {
                $major[$column] = json_list($major[$column]);
            }
            $major['field_of_study'] = pick($fields, $major['field_of_study_id']);
            $major['degree_level'] = pick($degreeLevels, $major['degree_level_id']);
            $major['tawjihi_branches'] = $branchesByMajor[$major['id']] ?? [];
            $major['offerings'] = $offeringsByMajor[$major['id']] ?? [];
        }
        unset($major);

        return $majors;
    }

    /** Tawjihi branch rows grouped by major id. */
    private static function branchesFor(array $majorIds): array
    {
        $rows = DB::select(
            'SELECT `mtb`.`major_id`, `tb`.* FROM `major_tawjihi_branch` `mtb`
             JOIN `tawjihi_branches` `tb` ON `tb`.`id` = `mtb`.`tawjihi_branch_id`
             WHERE `mtb`.`major_id` IN (' . DB::placeholders($majorIds) . ') ORDER BY `mtb`.`id`',
            $majorIds
        );

        $grouped = [];
        foreach ($rows as $row) {
            $majorId = $row['major_id'];
            unset($row['major_id']);
            $grouped[$majorId][] = $row;
        }

        return $grouped;
    }

    /** Offering rows (with 'institution' and 'faculty') grouped by major id. */
    private static function offeringsFor(array $majorIds): array
    {
        $offerings = DB::select(
            'SELECT * FROM `major_offerings` WHERE `major_id` IN (' . DB::placeholders($majorIds) . ') ORDER BY `id`',
            $majorIds
        );

        $institutions = DB::findMany('institutions', array_column($offerings, 'institution_id'));
        $faculties = DB::findMany('faculties', array_column($offerings, 'faculty_id'));

        $grouped = [];
        foreach ($offerings as $offering) {
            $offering['institution'] = $institutions[$offering['institution_id']] ?? null;
            $offering['faculty'] = pick($faculties, $offering['faculty_id']);
            $grouped[$offering['major_id']][] = $offering;
        }

        return $grouped;
    }

    public static function syncTawjihiBranches(int $majorId, array $branchIds): void
    {
        DB::sync('major_tawjihi_branch', 'major_id', $majorId, 'tawjihi_branch_id', $branchIds);
    }

    /**
     * Make the major taught at exactly these universities. Offerings that stay
     * keep their details (price, credit hours, ...); new ones start empty.
     */
    public static function syncInstitutions(int $majorId, array $institutionIds): void
    {
        DB::sync('major_offerings', 'major_id', $majorId, 'institution_id', $institutionIds);
    }
}
