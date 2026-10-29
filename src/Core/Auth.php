<?php

namespace App\Core;

/**
 * Password hashing and API tokens.
 *
 * Tokens work the way Laravel Sanctum's did, so tokens issued by the old app
 * stay valid: the client gets "<row id>|<random plaintext>", and the database
 * keeps only sha256(plaintext) in personal_access_tokens.token. A stolen
 * database dump therefore can't be replayed as a login.
 */
final class Auth
{
    // Value Laravel wrote to personal_access_tokens.tokenable_type; kept so old rows still match.
    private const TOKENABLE_TYPE = 'App\\Models\\User';

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function createToken(int $userId, string $name = 'api'): string
    {
        $plain = bin2hex(random_bytes(20));

        $id = DB::insert('personal_access_tokens', [
            'tokenable_type' => self::TOKENABLE_TYPE,
            'tokenable_id' => $userId,
            'name' => $name,
            'token' => hash('sha256', $plain),
            'abilities' => '["*"]',
        ]);

        return $id . '|' . $plain;
    }

    /** The token row for a bearer string, or null if it's unknown or expired. */
    public static function findToken(string $bearer): ?array
    {
        if (str_contains($bearer, '|')) {
            [$id, $plain] = explode('|', $bearer, 2);
            $row = ctype_digit($id) ? DB::find('personal_access_tokens', (int) $id) : null;
            if ($row !== null && ! hash_equals($row['token'], hash('sha256', $plain))) {
                $row = null;
            }
        } else {
            $row = DB::first('SELECT * FROM `personal_access_tokens` WHERE `token` = ?', [hash('sha256', $bearer)]);
        }

        if ($row === null || $row['tokenable_type'] !== self::TOKENABLE_TYPE) {
            return null;
        }

        if ($row['expires_at'] !== null && strtotime($row['expires_at'] . ' UTC') <= time()) {
            return null;
        }

        return $row;
    }

    public static function touchToken(int $tokenId): void
    {
        DB::statement('UPDATE `personal_access_tokens` SET `last_used_at` = ? WHERE `id` = ?', [DB::now(), $tokenId]);
    }

    public static function deleteToken(int $tokenId): void
    {
        DB::delete('personal_access_tokens', $tokenId);
    }

    /** Log a user out everywhere (used when they're banned or deleted). */
    public static function deleteTokensFor(int $userId): void
    {
        DB::statement(
            'DELETE FROM `personal_access_tokens` WHERE `tokenable_type` = ? AND `tokenable_id` = ?',
            [self::TOKENABLE_TYPE, $userId]
        );
    }
}
