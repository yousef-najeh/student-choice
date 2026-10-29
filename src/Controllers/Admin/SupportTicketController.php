<?php

namespace App\Controllers\Admin;

use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Validator;

final class SupportTicketController
{
    /** Every student's tickets, newest first, each with its owner's id/name/email. */
    public function index(Request $request): array
    {
        $page = Paginator::query($request, 'SELECT * FROM `support_tickets`', [], '`created_at` DESC, `id` DESC');

        $users = DB::findMany('users', array_column($page->items, 'user_id'));
        $page->map(function (array $ticket) use ($users) {
            $user = $users[$ticket['user_id']] ?? null;
            $ticket['user'] = $user ? ['id' => $user['id'], 'name' => $user['name'], 'email' => $user['email']] : null;

            return serialize_row($ticket);
        });

        return $page->toArray();
    }

    public function update(Request $request, int $id): array
    {
        DB::findOrFail('support_tickets', $id);
        $data = Validator::validate($request->all(), [
            'admin_reply' => ['required', 'string', 'max:5000'],
            'status' => ['sometimes', 'in:open,answered,closed'],
        ]);

        DB::update('support_tickets', $id, [
            'admin_reply' => $data['admin_reply'],
            'status' => $data['status'] ?? 'answered',
        ]);

        return serialize_row(DB::find('support_tickets', $id));
    }
}
