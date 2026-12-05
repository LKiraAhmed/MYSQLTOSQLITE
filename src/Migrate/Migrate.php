<?php

declare(strict_types=1);

namespace LCode\DatabaseMigrator\Migrate;

use LCode\DatabaseMigrator\Database\DatabaseInterface;
use LCode\DatabaseMigrator\Support\IdentifierValidator;

class Migrate
{
    public function __construct(
        private readonly DatabaseInterface $source,
        private readonly DatabaseInterface $destination,
    ) {}

    /**
     * Migrates a specific table (with optional column subset) or all tables when $sourceTable is null/empty.
     *
     * @param  array<int, string>|string|null  $columns
     */
    public function migrate(
        ?string $sourceTable = null,
        ?string $destinationTable = null,
        array|string|null $columns = '*',
    ): MigrationResult {
        $this->source->connect();
        $this->destination->connect();

        $rowsPerTable = [];

        if ($sourceTable === null || trim($sourceTable) === '') {
            foreach ($this->source->getTables() as $table) {
                $rowsPerTable[$table] = $this->migrateTable($table, $table, '*');
            }
        } else {
            $target = ($destinationTable !== null && trim($destinationTable) !== '')
                ? $destinationTable
                : $sourceTable;

            $rowsPerTable[$target] = $this->migrateTable($sourceTable, $target, $columns ?? '*');
        }

        return new MigrationResult(
            tablesMigrated: count($rowsPerTable),
            totalRowsMigrated: array_sum($rowsPerTable),
            rowsPerTable: $rowsPerTable,
        );
    }

    /**
     * @param  array<int, string>|string  $columns
     */
    private function migrateTable(string $sourceTable, string $destinationTable, array|string $columns): int
    {
        $safeSource = IdentifierValidator::assertValid($sourceTable, 'source table');
        $safeDest = IdentifierValidator::assertValid($destinationTable, 'destination table');

        $sourceSchema = $this->source->getColumns($safeSource);

        if ($columns === '*' || $columns === ['*']) {
            $selectedSchema = $sourceSchema;
        } else {
            $requested = is_array($columns)
                ? $columns
                : array_map('trim', explode(',', $columns));

            $safeRequested = IdentifierValidator::assertAllValid($requested, 'column');
            $selectedSchema = [];

            foreach ($safeRequested as $col) {
                $selectedSchema[$col] = $sourceSchema[$col] ?? 'TEXT';
            }
        }

        $columnNames = array_keys($selectedSchema);
        $this->destination->createTableIfNotExists($safeDest, $selectedSchema);

        $rows = $this->source->fetchAll($safeSource, $columnNames);

        return $this->destination->insertBatch($safeDest, $columnNames, $rows);
    }
}
