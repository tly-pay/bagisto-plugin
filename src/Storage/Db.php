<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Storage;

/**
 * The SQL port of the package tables. Laravel binds the application's database connection, so the
 * package joins Bagisto's transactions; tests bind SQLite. Statements stay portable between MySQL,
 * MariaDB, PostgreSQL and SQLite, and row locks are added only where the driver supports them.
 */
interface Db
{
    /** The table name with the connection's prefix. */
    public function table(string $name): string;

    /** @param array<string, mixed> $bind @return list<array<string, mixed>> */
    public function select(string $sql, array $bind = []): array;

    /** Runs an INSERT and returns the new auto-increment id. @param array<string, mixed> $bind */
    public function insert(string $sql, array $bind = []): int;

    /** Runs an UPDATE or DELETE and returns the affected row count. @param array<string, mixed> $bind */
    public function execute(string $sql, array $bind = []): int;

    /**
     * Runs the callback in one transaction, nested as a savepoint inside an open one.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed;

    /** ` FOR UPDATE` where the driver supports row locks, otherwise an empty string. */
    public function forUpdate(): string;

    /** Whether an exception is a unique constraint violation. */
    public function isUniqueViolation(\Throwable $error): bool;
}
