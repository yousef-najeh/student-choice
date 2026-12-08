<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Repositories\UserRepository;
use App\Resources\UserResource;

final class AuthController
{
    /**
     * Every student gets an (empty) profile row the moment they register, so
     * there's always exactly one for an admin to attach scholarships to.
     */
    public function register(Request $request): Response
    {
        $data = Validator::validate($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $userId = DB::transaction(function () use ($data) {
            $userId = DB::insert('users', [
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Auth::hashPassword($data['password']),
                'role' => 'student',
            ]);
            DB::insert('student_profiles', ['user_id' => $userId]);

            return $userId;
        });

        return Response::json([
            'user' => UserResource::make(UserRepository::findOrFail($userId)),
            'token' => Auth::createToken($userId),
        ], 201);
    }

    public function login(Request $request): Response
    {
        $data = Validator::validate($request->all(), [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = DB::first('SELECT * FROM `users` WHERE `email` = ?', [$data['email']]);

        if (! $user || ! Auth::verifyPassword($data['password'], $user['password'])) {
            throw new ValidationException(['email' => ['The provided credentials are incorrect.']]);
        }

        // Checked before a token is issued, so a banned user can't get a new one by logging in again.
        if ($user['is_banned']) {
            throw new HttpException(403, 'Your account has been banned.', ['reason' => $user['banned_reason']]);
        }

        return Response::json([
            'user' => UserResource::make(UserRepository::findOrFail($user['id'])),
            'token' => Auth::createToken($user['id']),
        ]);
    }

    public function logout(Request $request): array
    {
        Auth::deleteToken($request->token['id']);

        return ['message' => 'Logged out.'];
    }

    public function user(Request $request): array
    {
        return ['data' => UserResource::make(UserRepository::findOrFail($request->user['id']))];
    }

    /**
     * Save the student's result of the desires test and/or the skills test to
     * their profile, so the guidance test can reuse it later. Only the keys
     * that are sent are changed; sending null clears that result.
     *
     * Body: {desires?: {code: percent} | null,
     *        skills?: {top: [skill code, ...], percents: {code: percent}} | [skill code, ...] | null}
     */
    public function saveTestResults(Request $request): array
    {
        $user = $request->user;
        if ($user['role'] !== 'student') {
            throw new HttpException(403, 'Only students have test results.');
        }

        $changes = [];
        if ($request->has('desires')) {
            $desires = desire_percents($request->input('desires'));
            $changes['desires_result'] = $desires === null ? null : json_encode($desires);
        }
        if ($request->has('skills')) {
            // Either the full result {top: [codes], percents: {code: percent}},
            // or just the list of top codes.
            $skills = $request->input('skills');
            $known = array_column(config('nextstep.skills'), 'id');
            $top = is_array($skills) ? ($skills['top'] ?? (array_is_list($skills) ? $skills : [])) : [];
            $top = is_array($top) ? array_values(array_unique(array_intersect(array_filter($top, 'is_string'), $known))) : [];
            $percents = is_array($skills) ? code_percents($skills['percents'] ?? null, $known) : null;

            $changes['skills_result'] = $top || $percents ? json_encode(['top' => $top, 'percents' => $percents]) : null;
        }

        if ($changes) {
            // Students created before profiles existed may not have a row yet.
            $profileId = DB::firstOrCreate('student_profiles', ['user_id' => $user['id']]);
            DB::update('student_profiles', $profileId, $changes);
        }

        return ['data' => UserResource::make(UserRepository::findOrFail($user['id']))];
    }
}
