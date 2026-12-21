<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Infrastructure\Doctrine;

use InvalidArgumentException;

/**
 * The name of a table the stores write into their SQL: it comes from the configuration, never from a request, and is
 * still held to a form no platform quotes.
 */
final class TableName
{
    private function __construct()
    {
    }

    /**
     * @return non-empty-string
     *
     * @throws InvalidArgumentException when the name is not up to 63 lowercase letters, digits or "_", starting with a
     *                                  letter or "_"
     */
    public static function checked(string $name): string
    {
        if (1 !== preg_match('/^[a-z_][a-z0-9_]{0,62}$/D', $name, $matches)) {
            throw new InvalidArgumentException(\sprintf('"%s" is not a table name: up to 63 lowercase letters, digits or "_", not starting with a digit.', $name));
        }

        return $matches[0];
    }
}
