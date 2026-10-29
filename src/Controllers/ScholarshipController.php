<?php

namespace App\Controllers;

use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Resources\ScholarshipResource;

final class ScholarshipController
{
    /**
     * The public catalog of scholarship types. Who holds each one is private
     * and only exposed by the admin endpoint.
     */
    public function index(Request $request): array
    {
        return Paginator::query($request, 'SELECT * FROM `scholarships`')
            ->map([ScholarshipResource::class, 'make'])
            ->toResource();
    }

    public function show(Request $request, int $id): array
    {
        return ['data' => ScholarshipResource::make(DB::findOrFail('scholarships', $id))];
    }
}
