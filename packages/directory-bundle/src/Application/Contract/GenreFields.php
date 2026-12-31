<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Contract;

use Phil\DirectoryBundle\Domain\Exception\ListingRefused;

/**
 * The fields of a genre's own, defined by a named schema.
 */
interface GenreFields
{
    /**
     * The values to store for those given, checked against the schema.
     *
     * @param array<array-key, mixed> $values by the key of their field
     * @param array<array-key, mixed> $before the values the listing had
     *
     * @return array<string, mixed>
     *
     * @throws ListingRefused when a value is refused
     */
    public function stored(string $schema, array $values, array $before = []): array;

    /**
     * The values the person of the request sees, each with its field, in display order.
     *
     * @param array<array-key, mixed> $stored
     *
     * @return list<object>
     */
    public function shown(string $schema, array $stored): array;
}
