<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Infrastructure\Doctrine;

use JsonException;

/**
 * A JSON list of names, as the stores write the rights of a delegation and the accounts of a chain.
 */
final class Names
{
    private function __construct()
    {
    }

    /**
     * @return list<string>|null null when the JSON is not a flat list of strings
     *
     * @throws JsonException when it is not JSON, or nests deeper than a list
     */
    public static function fromJson(string $json): ?array
    {
        $decoded = json_decode($json, true, 2, \JSON_THROW_ON_ERROR);

        if (!\is_array($decoded) || !array_is_list($decoded)) {
            return null;
        }

        $names = [];

        foreach ($decoded as $name) {
            if (!\is_string($name)) {
                return null;
            }

            $names[] = $name;
        }

        return $names;
    }
}
