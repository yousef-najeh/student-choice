<?php

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Core\Validator;

/**
 * Saved results of the guidance test (assess.html).
 *
 * The matching itself runs in the browser (NextStep's scoreMajor in
 * public/js/app.js); the page posts the answers and the ranked majors it
 * produced, and they're stored as-is. The score is guidance only, so there's
 * nothing to gain from recomputing it here.
 */
final class AssessmentController
{
    private const MAX_RESULTS = 30;
    private const MAX_REASONS = 10;
    private const MAX_TEXT = 500;

    /** The logged-in user's saved results, newest first. */
    public function index(Request $request): array
    {
        $rows = DB::select(
            'SELECT * FROM `assessments` WHERE `user_id` = ? ORDER BY `created_at` DESC, `id` DESC',
            [$request->user['id']]
        );

        return ['data' => array_map(fn (array $row) => [
            'id' => $row['id'],
            'created_at' => iso_date($row['created_at']),
            'answers' => json_decode($row['answers'], true),
            'results' => json_decode($row['results'], true),
        ], $rows)];
    }

    /**
     * Body: {answers: {name, city, village, stream, canMove, gpa, desires, skills, finance},
     *        results: [{major_id, score, reasons: [..]}, ...]}
     */
    public function store(Request $request): Response
    {
        $data = Validator::validate($request->all(), [
            'answers' => ['required', 'array'],
            'results' => ['required', 'array', 'max:' . self::MAX_RESULTS],
        ]);

        $answers = $this->cleanAnswers($data['answers']);
        $results = $this->cleanResults($data['results']);

        $id = DB::insert('assessments', [
            'user_id' => $request->user['id'],
            'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE),
            'results' => json_encode($results, JSON_UNESCAPED_UNICODE),
        ]);

        return Response::json(['data' => [
            'id' => $id,
            'created_at' => iso_date(DB::find('assessments', $id)['created_at']),
            'answers' => $answers,
            'results' => $results,
        ]], 201);
    }

    public function destroy(Request $request, int $id): Response
    {
        $deleted = DB::statement('DELETE FROM `assessments` WHERE `id` = ? AND `user_id` = ?', [$id, $request->user['id']]);
        if (! $deleted) {
            throw new HttpException(404, 'Not found.');
        }

        return Response::noContent();
    }

    /** Keep only the known answer fields, with sane types and lengths. */
    private function cleanAnswers(array $answers): array
    {
        $text = fn ($value) => is_scalar($value) ? mb_substr(trim((string) $value), 0, self::MAX_TEXT) : '';
        $codes = fn ($value) => is_array($value) ? array_values(array_map($text, array_filter($value, 'is_scalar'))) : [];

        $gpa = $answers['gpa'] ?? null;
        $finance = $answers['finance'] ?? 'medium';

        return [
            'name' => $text($answers['name'] ?? ''),
            'city' => $text($answers['city'] ?? ''),
            // The village inside that city's area, or '' for living in the city itself.
            'village' => $text($answers['village'] ?? ''),
            'stream' => $text($answers['stream'] ?? ''),
            'canMove' => (bool) ($answers['canMove'] ?? false),
            'gpa' => is_numeric($gpa) ? max(0.0, min(100.0, (float) $gpa)) : null,
            'interests' => $codes($answers['interests'] ?? []),
            // The desires and hobbies test result used for this run; null if the student skipped it.
            'desires' => desire_percents($answers['desires'] ?? null),
            'skills' => $codes($answers['skills'] ?? []),
            'finance' => in_array($finance, ['low', 'medium', 'high'], true) ? $finance : 'medium',
        ];
    }

    /**
     * Each result must name an existing major. The major's name, icon and
     * category are stored with it, so the saved result still reads correctly
     * if the major is renamed or deleted later.
     */
    private function cleanResults(array $results): array
    {
        $ids = [];
        foreach ($results as $result) {
            if (is_array($result) && filter_var($result['major_id'] ?? null, FILTER_VALIDATE_INT) !== false) {
                $ids[] = (int) $result['major_id'];
            }
        }

        $majors = DB::findMany('majors', $ids);
        $fields = DB::findMany('fields_of_study', array_column($majors, 'field_of_study_id'));

        $clean = [];
        foreach ($results as $index => $result) {
            $major = is_array($result) ? ($majors[(int) ($result['major_id'] ?? 0)] ?? null) : null;
            if ($major === null) {
                throw new ValidationException(["results.$index" => ['The selected major is invalid.']]);
            }

            $reasons = is_array($result['reasons'] ?? null) ? $result['reasons'] : [];
            $clean[] = [
                'major_id' => $major['id'],
                'name' => $major['name'],
                'icon' => $major['icon'],
                'category' => pick($fields, $major['field_of_study_id'])['name'] ?? null,
                'score' => max(0, min(100, (int) ($result['score'] ?? 0))),
                'reasons' => array_values(array_map(
                    fn ($r) => mb_substr((string) $r, 0, self::MAX_TEXT),
                    array_slice(array_filter($reasons, 'is_scalar'), 0, self::MAX_REASONS)
                )),
            ];
        }

        return $clean;
    }
}
