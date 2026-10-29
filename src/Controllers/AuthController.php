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
}
