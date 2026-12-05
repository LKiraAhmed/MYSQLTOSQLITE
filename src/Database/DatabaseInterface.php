<?php

declare(strict_types=1);

namespace LCode\DatabaseMigrator\Database;

use PDO;

interface DatabaseInterface
{
    public function connect(): void;

    public function getConnection(): PDO;

    /**
     * @return array<int, string>
     */
    public function getTables(): array;

    /**
     * Returns an associative map of [columnName => normalizedSqlType].
     *
     * @return array<string, string>
     */
    public function getColumns(string $table): array;

    /**
     * @param  array<string, string>  $columns  Map of [columnName => sqlType]
     */
    public function createTableIfNotExists(string $table, array $columns): void;

    /**
     * @param  array<int, string>  $columns
     * @return array<int, array<string, mixed>>
     */
    public function fetchAll(string $table, array $columns): array;

    /**
     * @param  array<int, string>  $columns
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function insertBatch(string $table, array $columns, array $rows): int;
}
