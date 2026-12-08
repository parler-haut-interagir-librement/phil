<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Contract;

use DateTimeImmutable;
use Phil\ImportWizard\Plan\NaturalKey;

/**
 * The values the records already hold, for a lookup that can tell: the planner then shows, for each update, the fields
 * it changes. It is asked only for the records of the profile's type that the file updates, in chunks of at most 500
 * keys.
 */
interface CurrentValues
{
    /**
     * @param non-empty-list<NaturalKey> $keys
     *
     * @return array<string, array<string, string|int|bool|DateTimeImmutable|null>> by the text of the key, the values of
     *                                                                              the record by column; a column left
     *                                                                              out is not compared
     */
    public function current(string $type, array $keys): array;
}
