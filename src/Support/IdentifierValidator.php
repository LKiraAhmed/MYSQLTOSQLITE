<?php

declare(strict_types=1);

namespace LCode\DatabaseMigrator\Support;

use InvalidArgumentException;

final class IdentifierValidator
{
    private const PATTERN = '/^[a-zA-Z_][a-zA-Z0-9_]*$/';

    public static function assertValid(string $identifier, string $context = 'identifier'): string
    {
        $trimmed = trim($identifier);

        if ($trimmed === '' || preg_match(self::PATTERN, $trimmed) !== 1) {
            throw new InvalidArgumentException("Invalid SQL {$context}: '{$identifier}'.");
        }

        return $trimmed;
    }

    /**
     * @param  array<int, string>  $identifiers
     * @return array<int, string>
     */
    public static function assertAllValid(array $identifiers, string $context = 'column'): array
    {
        if ($identifiers === []) {
            throw new InvalidArgumentException("At least one {$context} is required.");
        }

        return array_values(array_map(
            static fn (string $name): string => self::assertValid($name, $context),
            $identifiers,
        ));
    }
}
