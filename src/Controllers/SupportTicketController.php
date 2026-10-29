<?php

namespace App\Controllers;

use App\Core\DB;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class SupportTicketController
{
    /** The logged-in user's own tickets, newest first. */
    public function index(Request $request): array
    {
        return Paginator::query($request, 'SELECT * FROM `support_tickets` WHERE `user_id` = ?', [$request->user['id']], '`created_at` DESC, `id` DESC')
            ->map('serialize_row')
            ->toArray();
    }

    public function store(Request $request): Response
    {
        $data = Validator::validate($request->all(), [
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $id = DB::insert('support_tickets', $data + ['user_id' => $request->user['id']]);

        return Response::json(serialize_row(DB::find('support_tickets', $id)), 201);
    }
}
