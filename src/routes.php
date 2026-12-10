<?php

/**
 * Every route in the app. /api/* routes return JSON.
 *
 * The pages themselves are NextStep's static .html files in public/, served
 * directly by the web server, so they don't appear here. The exceptions are
 * "/" and /js/data.js, which NextStep's scripts load as their catalog and
 * which is generated from the database.
 *
 * Pages that need a login (my-results.html, admin.html) check it in the
 * browser: the API token lives in localStorage, which the server never sees
 * on a normal page load.
 */

use App\Controllers\Admin;
use App\Controllers\AssessmentController;
use App\Controllers\AuthController;
use App\Controllers\CatalogController;
use App\Controllers\ChatController;
use App\Controllers\FeedbackController;
use App\Controllers\Lookup;
use App\Controllers\ScholarshipController;
use App\Controllers\SupportTicketController;
use App\Core\Middleware;
use App\Core\Response;
use App\Core\Router;

return function (Router $r): void {
    $auth = [[Middleware::class, 'authenticate'], [Middleware::class, 'notBanned']];
    $admin = [...$auth, [Middleware::class, 'admin']];

    // --- Auth ---
    $r->post('/api/register', [AuthController::class, 'register']);
    $r->post('/api/login', [AuthController::class, 'login']);
    $r->post('/api/logout', [AuthController::class, 'logout'], $auth);
    $r->get('/api/user', [AuthController::class, 'user'], $auth);
    $r->put('/api/user/test-results', [AuthController::class, 'saveTestResults'], $auth);

    // --- Saved guidance-test results & support tickets ---
    $r->get('/api/assessments', [AssessmentController::class, 'index'], $auth);
    $r->post('/api/assessments', [AssessmentController::class, 'store'], $auth);
    $r->delete('/api/assessments/{id}', [AssessmentController::class, 'destroy'], $auth);
    $r->get('/api/support-tickets', [SupportTicketController::class, 'index'], $auth);
    $r->post('/api/support-tickets', [SupportTicketController::class, 'store'], $auth);

    // --- Chat assistant ---
    $r->post('/api/chat', [ChatController::class, 'send'], $auth);

    // --- Feedback (profile.html sends it; the home page shows the best-rated) ---
    $r->get('/api/feedback', [FeedbackController::class, 'index']);
    $r->get('/api/feedback/mine', [FeedbackController::class, 'mine'], $auth);
    $r->put('/api/feedback/mine', [FeedbackController::class, 'save'], $auth);
    $r->delete('/api/feedback/mine', [FeedbackController::class, 'destroy'], $auth);

    // --- Admin ---
    $resources = [
        'institutions' => Admin\InstitutionController::class,
        'faculties' => Admin\FacultyController::class,
        'campuses' => Admin\CampusController::class,
        'majors' => Admin\MajorController::class,
        'scholarships' => Admin\ScholarshipController::class,
        'villages' => Admin\VillageController::class,
        'city-routes' => Admin\CityRouteController::class,
    ];
    foreach ($resources as $uri => $controller) {
        $r->get("/api/admin/$uri", [$controller, 'index'], $admin);
        $r->post("/api/admin/$uri", [$controller, 'store'], $admin);
        $r->put("/api/admin/$uri/{id}", [$controller, 'update'], $admin);
        $r->delete("/api/admin/$uri/{id}", [$controller, 'destroy'], $admin);
    }
    $r->get('/api/admin/institutions/{id}', [Admin\InstitutionController::class, 'show'], $admin);

    $lookups = [
        'regions' => Lookup\RegionController::class,
        'cities' => Lookup\CityController::class,
        'degree-levels' => Lookup\DegreeLevelController::class,
        'fields-of-study' => Lookup\FieldOfStudyController::class,
        'tawjihi-branches' => Lookup\TawjihiBranchController::class,
    ];
    foreach ($lookups as $uri => $controller) {
        $r->post("/api/admin/$uri", [$controller, 'store'], $admin);
        $r->put("/api/admin/$uri/{id}", [$controller, 'update'], $admin);
        $r->delete("/api/admin/$uri/{id}", [$controller, 'destroy'], $admin);
    }

    $r->get('/api/admin/students', [Admin\StudentController::class, 'index'], $admin);
    $r->get('/api/admin/students/{id}', [Admin\StudentController::class, 'show'], $admin);
    $r->post('/api/admin/students', [Admin\StudentController::class, 'store'], $admin);
    $r->put('/api/admin/students/{id}', [Admin\StudentController::class, 'update'], $admin);
    $r->delete('/api/admin/students/{id}', [Admin\StudentController::class, 'destroy'], $admin);
    $r->post('/api/admin/students/{id}/ban', [Admin\StudentController::class, 'ban'], $admin);
    $r->post('/api/admin/students/{id}/unban', [Admin\StudentController::class, 'unban'], $admin);

    $r->get('/api/admin/feedback', [Admin\FeedbackController::class, 'index'], $admin);
    $r->put('/api/admin/feedback/{id}', [Admin\FeedbackController::class, 'update'], $admin);
    $r->delete('/api/admin/feedback/{id}', [Admin\FeedbackController::class, 'destroy'], $admin);

    $r->get('/api/admin/support-tickets', [Admin\SupportTicketController::class, 'index'], $admin);
    $r->put('/api/admin/support-tickets/{id}', [Admin\SupportTicketController::class, 'update'], $admin);

    // --- Public browsing (catalog, scholarships, dropdown lookups) ---
    $r->get('/js/data.js', [CatalogController::class, 'dataJs']);
    $r->get('/api/majors', [CatalogController::class, 'majors']);
    $r->get('/api/majors/{id}', [CatalogController::class, 'major']);
    $r->get('/api/universities', [CatalogController::class, 'universities']);
    $r->get('/api/stats', [CatalogController::class, 'stats']);
    $r->get('/api/scholarships', [ScholarshipController::class, 'index']);
    $r->get('/api/scholarships/{id}', [ScholarshipController::class, 'show']);

    foreach ($lookups as $uri => $controller) {
        $r->get("/api/$uri", [$controller, 'index']);
    }

    // --- Pages ---
    $r->get('/', fn () => Response::redirect('/index.html'));
};
