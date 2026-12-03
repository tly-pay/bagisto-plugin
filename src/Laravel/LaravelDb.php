<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel;

use Illuminate\Database\Connection;
use TlyPay\Bagisto\Storage\Db;
use TlyPay\Bagisto\Storage\Sql;

/** The package SQL port on the application's database connection, inside its transactions. */
final class LaravelDb implements Db
{
    public function __construct(private Connection $connection) {}

    public function table(string $name): string
    {
        return $this->connection->getTablePrefix() . $name;
    }

    public function select(string $sql, array $bind = []): array
    {
        [$sql, $values] = Sql::positional($sql, $bind);
        return array_map(static fn(object $row): array => (array) $row, $this->connection->select($sql, $values));
    }

    public function insert(string $sql, array $bind = []): int
    {
        [$sql, $values] = Sql::positional($sql, $bind);
        $this->connection->insert($sql, $values);
        return (int) $this->connection->getPdo()->lastInsertId();
    }

    public function execute(string $sql, array $bind = []): int
    {
        [$sql, $values] = Sql::positional($sql, $bind);
        return $this->connection->affectingStatement($sql, $values);
    }

    public function transaction(callable $callback): mixed
    {
        return $this->connection->transaction(static fn() => $callback());
    }

    public function forUpdate(): string
    {
        return in_array($this->connection->getDriverName(), ['mysql', 'mariadb', 'pgsql'], true) ? ' FOR UPDATE' : '';
    }

    public function isUniqueViolation(\Throwable $error): bool
    {
        if ($error instanceof \Illuminate\Database\UniqueConstraintViolationException) {
            return true;
        }
        return $error instanceof \PDOException && in_array((string) $error->getCode(), ['23000', '23505'], true);
    }
}
