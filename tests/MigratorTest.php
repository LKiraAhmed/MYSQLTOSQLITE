<?php

declare(strict_types=1);

namespace LCode\DatabaseMigrator\Tests;

use InvalidArgumentException;
use LCode\DatabaseMigrator\Database\SQLiteDatabase;
use LCode\DatabaseMigrator\Migrate\Migrate;
use PHPUnit\Framework\TestCase;

final class MigratorTest extends TestCase
{
    public function test_migrates_all_tables_and_preserves_rows(): void
    {
        $source = new SQLiteDatabase(':memory:');
        $dest = new SQLiteDatabase(':memory:');

        $source->connect();
        $source->getConnection()->exec('CREATE TABLE users (id INTEGER, name TEXT, score REAL)');
        $source->getConnection()->exec("INSERT INTO users (id, name, score) VALUES (1, 'Ahmed', 98.5), (2, 'Sara', 95.0)");

        $migrator = new Migrate($source, $dest);
        $result = $migrator->migrate();

        $this->assertSame(1, $result->tablesMigrated);
        $this->assertSame(2, $result->totalRowsMigrated);
        $this->assertSame(['users' => 2], $result->rowsPerTable);

        $migratedRows = $dest->fetchAll('users', ['id', 'name', 'score']);
        $this->assertCount(2, $migratedRows);
        $this->assertSame('Ahmed', $migratedRows[0]['name']);
    }

    public function test_migrates_custom_column_subset_to_renamed_table(): void
    {
        $source = new SQLiteDatabase(':memory:');
        $dest = new SQLiteDatabase(':memory:');

        $source->connect();
        $source->getConnection()->exec('CREATE TABLE products (id INTEGER, name TEXT, secret_cost REAL)');
        $source->getConnection()->exec("INSERT INTO products (id, name, secret_cost) VALUES (10, 'Keyboard', 40.0)");

        $migrator = new Migrate($source, $dest);
        $result = $migrator->migrate('products', 'public_products', ['id', 'name']);

        $this->assertSame(1, $result->totalRowsMigrated);
        $this->assertSame(['id' => 'INTEGER', 'name' => 'TEXT'], $dest->getColumns('public_products'));
    }

    public function test_rejects_sql_injection_in_table_and_column_identifiers(): void
    {
        $source = new SQLiteDatabase(':memory:');
        $dest = new SQLiteDatabase(':memory:');

        $migrator = new Migrate($source, $dest);

        $this->expectException(InvalidArgumentException::class);
        $migrator->migrate('users; DROP TABLE users;--', 'users');
    }
}
