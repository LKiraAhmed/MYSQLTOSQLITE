<?php

declare(strict_types=1);

namespace LCode\DatabaseMigrator\Database;

use LCode\DatabaseMigrator\Support\IdentifierValidator;
use PDO;
use PDOException;
use RuntimeException;

class SQLiteDatabase implements DatabaseInterface
{
    private ?PDO $connection = null;

    public function __construct(
        private readonly string $filePath,
    ) {}

    public function connect(): void
    {
        if ($this->connection !== null) {
            return;
        }

        try {
            $this->connection = new PDO('sqlite:'.$this->filePath, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('SQLite connection failed: '.$e->getMessage(), 0, $e);
        }
    }

    public function getConnection(): PDO
    {
        if ($this->connection === null) {
            $this->connect();
        }

        /** @var PDO $conn */
        $conn = $this->connection;

        return $conn;
    }

    public function getTables(): array
    {
        $stmt = $this->getConnection()->query(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
        );

        return $stmt ? array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)) : [];
    }

    public function getColumns(string $table): array
    {
        $safeTable = IdentifierValidator::assertValid($table, 'table');
        $stmt = $this->getConnection()->query("PRAGMA table_info(\"{$safeTable}\")");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $columns = [];
        foreach ($rows as $row) {
            $name = IdentifierValidator::assertValid((string) $row['name'], 'column');
            $columns[$name] = $this->normalizeType((string) ($row['type'] ?? 'TEXT'));
        }

        return $columns;
    }

    public function createTableIfNotExists(string $table, array $columns): void
    {
        $safeTable = IdentifierValidator::assertValid($table, 'table');
        $definitions = [];

        foreach ($columns as $name => $type) {
            $safeCol = IdentifierValidator::assertValid($name, 'column');
            $safeType = $this->normalizeType($type);
            $definitions[] = "\"{$safeCol}\" {$safeType}";
        }

        $sql = sprintf('CREATE TABLE IF NOT EXISTS "%s" (%s)', $safeTable, implode(', ', $definitions));
        $this->getConnection()->exec($sql);
    }

    public function fetchAll(string $table, array $columns): array
    {
        $safeTable = IdentifierValidator::assertValid($table, 'table');
        $safeColumns = IdentifierValidator::assertAllValid($columns, 'column');
        $quotedCols = implode(', ', array_map(static fn (string $c): string => "\"{$c}\"", $safeColumns));

        $stmt = $this->getConnection()->query("SELECT {$quotedCols} FROM \"{$safeTable}\"");

        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function insertBatch(string $table, array $columns, array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        $safeTable = IdentifierValidator::assertValid($table, 'table');
        $safeColumns = IdentifierValidator::assertAllValid($columns, 'column');
        $quotedCols = implode(', ', array_map(static fn (string $c): string => "\"{$c}\"", $safeColumns));
        $placeholders = implode(', ', array_fill(0, count($safeColumns), '?'));

        $pdo = $this->getConnection();
        $stmt = $pdo->prepare("INSERT INTO \"{$safeTable}\" ({$quotedCols}) VALUES ({$placeholders})");

        $pdo->beginTransaction();
        try {
            $inserted = 0;
            foreach ($rows as $row) {
                $values = array_map(static fn (string $col): mixed => $row[$col] ?? null, $safeColumns);
                $stmt->execute($values);
                $inserted++;
            }
            $pdo->commit();

            return $inserted;
        } catch (PDOException $e) {
            $pdo->rollBack();
            throw new RuntimeException("SQLite batch insert failed on '{$safeTable}': ".$e->getMessage(), 0, $e);
        }
    }

    private function normalizeType(string $type): string
    {
        $upper = strtoupper($type);

        if (str_contains($upper, 'INT')) {
            return 'INTEGER';
        }
        if (str_contains($upper, 'REAL') || str_contains($upper, 'FLOA') || str_contains($upper, 'DOUB') || str_contains($upper, 'DEC')) {
            return 'REAL';
        }
        if (str_contains($upper, 'BLOB')) {
            return 'BLOB';
        }

        return 'TEXT';
    }
}
