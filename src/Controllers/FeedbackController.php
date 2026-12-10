<?php

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Validator;

/**
 * Students' feedback on the site (the "رأيك" card on profile.html), and the
 * public list the home page shows. One feedback per student: sending again
 * replaces it.
 */
final class FeedbackController
{
    // The home page features the best-rated feedback only: 4 and 5 stars,
    // highest first, then the most recent.
    private const HOME_MIN_RATING = 4;

    private const HOME_LIMIT = 6;

    /**
     * Public: feedback for the home page. Only the first name goes out, never
     * the full name or email; hidden feedback and banned students are left out.
     */
    public function index(): array
    {
        $rows = DB::select(
            'SELECT f.`rating`, f.`message`, f.`updated_at`, u.`name`
             FROM `feedback` f
             JOIN `users` u ON u.`id` = f.`user_id`
             WHERE f.`is_hidden` = 0 AND u.`is_banned` = 0 AND f.`rating` >= ?
             ORDER BY f.`rating` DESC, f.`updated_at` DESC, f.`id` DESC
             LIMIT ' . self::HOME_LIMIT,
            [self::HOME_MIN_RATING]
        );

        return array_map(fn (array $row) => [
            'name' => first_name($row['name']),
            'rating' => (int) $row['rating'],
            'message' => $row['message'],
            'date' => iso_date($row['updated_at']),
        ], $rows);
    }

    /** The logged-in student's own feedback, or null if they haven't sent any. */
    public function mine(Request $request): array
    {
        return ['feedback' => $this->find((int) $request->user['id'])];
    }

    /** Create or replace the logged-in student's feedback. */
    public function save(Request $request): array
    {
        if ($request->user['role'] !== 'student') {
            throw new HttpException(403, 'Only students can leave feedback.');
        }

        $data = Validator::validate($request->all(), [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'message' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $values = ['rating' => (int) $data['rating'], 'message' => $data['message']];

        $userId = (int) $request->user['id'];
        $existing = $this->find($userId);
        if ($existing) {
            // An admin's "hidden" stays as it was: editing the text doesn't bring it back.
            DB::update('feedback', $existing['id'], $values);
        } else {
            DB::insert('feedback', $values + ['user_id' => $userId]);
        }

        return ['feedback' => $this->find($userId)];
    }

    public function destroy(Request $request): array
    {
        DB::statement('DELETE FROM `feedback` WHERE `user_id` = ?', [$request->user['id']]);

        return ['feedback' => null];
    }

    private function find(int $userId): ?array
    {
        $row = DB::first('SELECT `id`, `rating`, `message`, `is_hidden`, `created_at`, `updated_at` FROM `feedback` WHERE `user_id` = ?', [$userId]);
        if ($row === null) {
            return null;
        }

        $row['rating'] = (int) $row['rating'];
        $row['is_hidden'] = (bool) $row['is_hidden'];

        return serialize_row($row);
    }
}
