<?php

namespace App\Core;

use PDO;

/**
 * Thin PDO wrapper (MySQL). Every query goes through prepared statements;
 * table and column names passed to the helpers below always come from code,
 * never from request input.
 *
 * insert()/update() fill in created_at/updated_at automatically, since every
 * table in database/schema.sql has them.
 */
final class DB
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            self::$pdo = self::connect(true);
        }

        return self::$pdo;
    }

    /**
     * Open a new connection. $withDatabase = false connects to the server only,
     * which bin/setup.php uses to create the database if it doesn't exist yet.
     */
    public static function connect(bool $withDatabase): PDO
    {
        $c = config('database');
        $dsn = "mysql:host={$c['host']};port={$c['port']};charset=utf8mb4";
        if ($withDatabase) {
            $dsn .= ";dbname={$c['database']}";
        }

        $pdo = new PDO($dsn, $c['username'], $c['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");

        return $pdo;
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    public static function select(string $sql, array $params = []): array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute(array_values($params));

        return $stmt->fetchAll();
    }

    public static function first(string $sql, array $params = []): ?array
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute(array_values($params));
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute(array_values($params));
        $value = $stmt->fetchColumn();

        return $value === false ? null : $value;
    }

    /** Run a write query and return the number of affected rows. */
    public static function statement(string $sql, array $params = []): int
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute(array_values($params));

        return $stmt->rowCount();
    }

    public static function find(string $table, int $id): ?array
    {
        return self::first("SELECT * FROM `$table` WHERE `id` = ?", [$id]);
    }

    /** Like find(), but a missing row becomes a 404 response. */
    public static function findOrFail(string $table, int $id): array
    {
        return self::find($table, $id) ?? throw new HttpException(404, 'Not found.');
    }

    /**
     * Fetch rows whose id is in $ids, keyed by id. Nulls and duplicates in $ids
     * are ignored, so a column like array_column($majors, 'faculty_id') can be
     * passed straight in.
     */
    public static function findMany(string $table, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => $id !== null)));
        if (! $ids) {
            return [];
        }

        $rows = self::select("SELECT * FROM `$table` WHERE `id` IN (" . self::placeholders($ids) . ')', $ids);

        return array_column($rows, null, 'id');
    }

    public static function insert(string $table, array $data): int
    {
        $now = self::now();
        $data += ['created_at' => $now, 'updated_at' => $now];

        $columns = implode(', ', array_map(fn ($c) => "`$c`", array_keys($data)));
        self::statement("INSERT INTO `$table` ($columns) VALUES (" . self::placeholders($data) . ')', $data);

        return (int) self::pdo()->lastInsertId();
    }

    /** Id of the row matching every column in $where, inserting it (plus $extra) if missing. */
    public static function firstOrCreate(string $table, array $where, array $extra = []): int
    {
        $conditions = implode(' AND ', array_map(fn ($c) => "`$c` = ?", array_keys($where)));
        $id = self::value("SELECT `id` FROM `$table` WHERE $conditions LIMIT 1", $where);

        return $id ? (int) $id : self::insert($table, $where + $extra);
    }

    public static function update(string $table, int $id, array $data): void
    {
        $data['updated_at'] = self::now();

        $sets = implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($data)));
        self::statement("UPDATE `$table` SET $sets WHERE `id` = ?", [...array_values($data), $id]);
    }

    public static function delete(string $table, int $id): void
    {
        self::statement("DELETE FROM `$table` WHERE `id` = ?", [$id]);
    }

    /**
     * Make the pivot rows for one owner exactly match $relatedIds: rows not in
     * the list are removed, missing ones are added, existing ones are kept.
     */
    public static function sync(string $pivot, string $ownerColumn, int $ownerId, string $relatedColumn, array $relatedIds): void
    {
        $relatedIds = array_values(array_unique(array_map('intval', $relatedIds)));

        $current = array_map('intval', array_column(
            self::select("SELECT `$relatedColumn` FROM `$pivot` WHERE `$ownerColumn` = ?", [$ownerId]),
            $relatedColumn
        ));

        $detach = array_values(array_diff($current, $relatedIds));
        if ($detach) {
            self::statement(
                "DELETE FROM `$pivot` WHERE `$ownerColumn` = ? AND `$relatedColumn` IN (" . self::placeholders($detach) . ')',
                [$ownerId, ...$detach]
            );
        }

        foreach (array_diff($relatedIds, $current) as $relatedId) {
            self::insert($pivot, [$ownerColumn => $ownerId, $relatedColumn => $relatedId]);
        }
    }

    public static function transaction(callable $callback): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();

        try {
            $result = $callback();
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** "?, ?, ?" for an IN (...) list or VALUES (...) of count($values). */
    public static function placeholders(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }
}
