<?php

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

/** All students' feedback for the admin panel's "الآراء" tab: list, hide/show, delete. */
final class FeedbackController
{
    /** Newest first, each with its student's id/name/email. */
    public function index(Request $request): array
    {
        $page = Paginator::query($request, 'SELECT * FROM `feedback`', [], '`updated_at` DESC, `id` DESC');

        $users = DB::findMany('users', array_column($page->items, 'user_id'));
        $page->map(function (array $row) use ($users) {
            $user = $users[$row['user_id']] ?? null;
            $row['rating'] = (int) $row['rating'];
            $row['is_hidden'] = (bool) $row['is_hidden'];
            $row['user'] = $user ? ['id' => $user['id'], 'name' => $user['name'], 'email' => $user['email']] : null;

            return serialize_row($row);
        });

        return $page->toArray();
    }

    /** Hide feedback from the home page, or show it again: { "is_hidden": 1 } or { "is_hidden": 0 }. */
    public function update(Request $request, int $id): array
    {
        DB::findOrFail('feedback', $id);
        $data = Validator::validate($request->all(), ['is_hidden' => ['required', 'in:0,1']]);

        DB::update('feedback', $id, ['is_hidden' => (int) $data['is_hidden']]);

        return serialize_row(DB::find('feedback', $id));
    }

    public function destroy(Request $request, int $id): Response
    {
        DB::findOrFail('feedback', $id);
        DB::delete('feedback', $id);

        return Response::noContent();
    }
}
