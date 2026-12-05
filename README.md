# MYSQLTOSQLITE (`l-code/database-migrator`)

A lightweight, **SOLID** PHP 8.2+ PDO library for migrating tables and custom column subsets between **MySQL** and **SQLite** with strict SQL identifier validation, atomic transactional batch inserts, and zero framework dependencies.

---

## Features

- **SOLID & Driver-Agnostic:** Depends on `DatabaseInterface` (`MySQLDatabase`, `SQLiteDatabase`), enabling MySQL → SQLite, SQLite → MySQL, or SQLite → SQLite migrations.
- **SQL Injection Protection:** `IdentifierValidator` enforces strict identifier allow-listing (`/^[a-zA-Z_][a-zA-Z0-9_]*$/`) on every table and column name, paired with prepared statements for all values.
- **Atomic Batch Inserts:** All row writes execute inside PDO transactions with automatic rollback on failure.
- **Typed Result DTO:** `Migrate::migrate()` returns a `MigrationResult` object (`tablesMigrated`, `totalRowsMigrated`, `rowsPerTable`) with zero side-effect `echo` output.

---

## Usage

```php
<?php

require 'vendor/autoload.php';

use LCode\DatabaseMigrator\Database\MySQLDatabase;
use LCode\DatabaseMigrator\Database\SQLiteDatabase;
use LCode\DatabaseMigrator\Migrate\Migrate;

$source = new MySQLDatabase('127.0.0.1', 'app_db', 'root', 'secret');
$destination = new SQLiteDatabase(__DIR__ . '/backup.sqlite');

$migrator = new Migrate($source, $destination);

// 1. Migrate all tables
$result = $migrator->migrate();

// 2. Migrate a specific table with selected columns
$result = $migrator->migrate('users', 'users_archive', ['id', 'name', 'email']);

echo "Migrated {$result->totalRowsMigrated} rows across {$result->tablesMigrated} table(s).";
```

---

## Testing

```bash
composer install
composer test
```
