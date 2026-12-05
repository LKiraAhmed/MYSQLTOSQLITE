<?php

declare(strict_types=1);

namespace LCode\DatabaseMigrator\Migrate;

final class MigrationResult
{
    /**
     * @param  array<string, int>  $rowsPerTable
     */
    public function __construct(
        public readonly int $tablesMigrated,
        public readonly int $totalRowsMigrated,
        public readonly array $rowsPerTable,
    ) {}
}
