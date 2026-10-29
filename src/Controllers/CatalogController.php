<?php

namespace App\Controllers;

use App\Catalog\NextStepCatalog;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\MajorRepository;

/**
 * Public, read-only catalog for the NextStep pages.
 */
final class CatalogController
{
    /** NextStep's data.js, generated from the database (see views/data.js.php). */
    public function dataJs(Request $request): Response
    {
        return Response::view('data.js', [
            'cities' => NextStepCatalog::cities(),
            'streams' => NextStepCatalog::streams(),
            'interests' => config('nextstep.interests'),
            'skills' => config('nextstep.skills'),
            'universities' => NextStepCatalog::universities(),
            'majors' => NextStepCatalog::majors(),
        ])->withHeaders([
            'Content-Type' => 'application/javascript; charset=utf-8',
            // Always fetch fresh, so admin changes show up on the next page load.
            'Cache-Control' => 'no-cache',
        ]);
    }

    /** Every major, in the same shape as MAJORS in data.js. */
    public function majors(Request $request): array
    {
        return NextStepCatalog::majors();
    }

    public function major(Request $request, int $id): array
    {
        return NextStepCatalog::major(MajorRepository::findOrFail($id));
    }

    /** Every university, in the same shape as UNIVERSITIES in data.js. */
    public function universities(Request $request): array
    {
        return NextStepCatalog::universities();
    }
}
