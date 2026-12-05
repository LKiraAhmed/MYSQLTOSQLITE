<?php

declare(strict_types=1);

namespace LCode\DatabaseMigrator\Database;

use LCode\DatabaseMigrator\Support\IdentifierValidator;
use PDO;
use PDOException;
use RuntimeException;

class MySQLDatabase implements DatabaseInterface
{
    private ?PDO $connection = null;

    public function __construct(
        private readonly string $host,
        private readonly string $database,
        private readonly string $username,
        private readonly string $password,
        private readonly int $port = 3306,
        private readonly string $charset = 'utf8mb4',
    ) {}

    public function connect(): void
    {
        if ($this->connection !== null) {
            return;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $this->host,
            $this->port,
            $this->database,
            $this->charset,
        );

        try {
            $this->connection = new PDO($dsn, $this->username, $this->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('MySQL connection failed: '.$e->getMessage(), 0, $e);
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
        $stmt = $this->getConnection()->query('SHOW TABLES');

        return $stmt ? array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)) : [];
    }

    public function getColumns(string $table): array
    {
        $safeTable = IdentifierValidator::assertValid($table, 'table');
        $stmt = $this->getConnection()->query("DESCRIBE `{$safeTable}`");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        $columns = [];
        foreach ($rows as $row) {
            $name = IdentifierValidator::assertValid((string) $row['Field'], 'column');
            $columns[$name] = $this->normalizeType((string) $row['Type']);
        }

        return $columns;
    }

    public function createTableIfNotExists(string $table, array $columns): void
    {
        $safeTable = IdentifierValidator::assertValid($table, 'table');
        $definitions = [];

        foreach ($columns as $name => $type) {
            $safeCol = IdentifierValidator::assertValid($name, 'column');
            $definitions[] = "`{$safeCol}` {$this->mapToMySqlType($type)}";
        }

        $sql = sprintf('CREATE TABLE IF NOT EXISTS `%s` (%s)', $safeTable, implode(', ', $definitions));
        $this->getConnection()->exec($sql);
    }

    public function fetchAll(string $table, array $columns): array
    {
        $safeTable = IdentifierValidator::assertValid($table, 'table');
        $safeColumns = IdentifierValidator::assertAllValid($columns, 'column');
        $quotedCols = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $safeColumns));

        $stmt = $this->getConnection()->query("SELECT {$quotedCols} FROM `{$safeTable}`");

        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function insertBatch(string $table, array $columns, array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        $safeTable = IdentifierValidator::assertValid($table, 'table');
        $safeColumns = IdentifierValidator::assertAllValid($columns, 'column');
        $quotedCols = implode(', ', array_map(static fn (string $c): string => "`{$c}`", $safeColumns));
        $placeholders = implode(', ', array_fill(0, count($safeColumns), '?'));

        $pdo = $this->getConnection();
        $stmt = $pdo->prepare("INSERT INTO `{$safeTable}` ({$quotedCols}) VALUES ({$placeholders})");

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
            throw new RuntimeException("MySQL batch insert failed on '{$safeTable}': ".$e->getMessage(), 0, $e);
        }
    }

    private function normalizeType(string $mysqlType): string
    {
        $lower = strtolower($mysqlType);

        if (str_contains($lower, 'int')) {
            return 'INTEGER';
        }
        if (str_contains($lower, 'float') || str_contains($lower, 'double') || str_contains($lower, 'decimal')) {
            return 'REAL';
        }
        if (str_contains($lower, 'blob') || str_contains($lower, 'binary')) {
            return 'BLOB';
        }

        return 'TEXT';
    }

    private function mapToMySqlType(string $normalizedType): string
    {
        return match (strtoupper($normalizedType)) {
            'INTEGER' => 'BIGINT',
            'REAL' => 'DOUBLE',
            'BLOB' => 'LONGBLOB',
            default => 'TEXT',
        };
    }
}
