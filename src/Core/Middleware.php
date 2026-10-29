<?php

namespace App\Core;

/**
 * Route middleware. Each one runs before the controller and throws an
 * HttpException to stop the request. Order matters: authenticate must run
 * first so the others can read $request->user.
 */
final class Middleware
{
    /** Resolve the bearer token to a user, or 401. */
    public static function authenticate(Request $request): void
    {
        $bearer = $request->bearerToken();
        $token = $bearer ? Auth::findToken($bearer) : null;
        $user = $token ? DB::find('users', (int) $token['tokenable_id']) : null;

        if ($user === null) {
            throw new HttpException(401, 'Unauthenticated.');
        }

        Auth::touchToken($token['id']);

        $request->user = $user;
        $request->token = $token;
    }

    /**
     * Re-check the ban on every request, not just at login. A banned user's
     * token is revoked on the spot. In practice banning already deletes all of
     * their tokens (StudentController::ban), so this is a backstop.
     */
    public static function notBanned(Request $request): void
    {
        if ($request->user && $request->user['is_banned']) {
            Auth::deleteToken($request->token['id']);

            throw new HttpException(403, 'Your account has been banned.', [
                'reason' => $request->user['banned_reason'],
            ]);
        }
    }

    public static function admin(Request $request): void
    {
        if (! $request->user || $request->user['role'] !== 'admin') {
            throw new HttpException(403, 'This action is restricted to administrators.');
        }
    }
}
