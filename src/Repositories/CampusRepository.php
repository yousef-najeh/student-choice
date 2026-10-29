<?php

namespace App\Repositories;

use App\Core\DB;

/**
 * Attaches the nested relations the admin campus/institution screens show.
 */
final class CampusRepository
{
    /**
     * Adds 'city' (with its 'region') to each campus row. Keys of $campuses are
     * preserved.
     */
    public static function withCity(array $campuses): array
    {
        $cities = DB::findMany('cities', array_column($campuses, 'city_id'));
        $regions = DB::findMany('regions', array_column($cities, 'region_id'));

        foreach ($campuses as &$campus) {
            $city = $cities[$campus['city_id']] ?? null;
            if ($city !== null) {
                $city['region'] = $regions[$city['region_id']] ?? null;
            }
            $campus['city'] = $city;
        }
        unset($campus);

        return $campuses;
    }

    /** Adds 'institution' to each row that has an institution_id (campuses, faculties). */
    public static function withInstitution(array $rows): array
    {
        $institutions = DB::findMany('institutions', array_column($rows, 'institution_id'));

        foreach ($rows as &$row) {
            $row['institution'] = $institutions[$row['institution_id']] ?? null;
        }
        unset($row);

        return $rows;
    }
}
