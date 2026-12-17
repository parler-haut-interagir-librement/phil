<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Exception;

use InvalidArgumentException;

/**
 * Required fields left blank, named in `$fields`: `summary` for a field, `decisions` for rows without a row, and
 * `decisions.2.owner` for a column of the second row.
 */
final class MissingFields extends InvalidArgumentException implements ContentTemplatesExceptionInterface
{
    /**
     * @param non-empty-list<string> $fields
     */
    public function __construct(
        public readonly array $fields,
    ) {
        parent::__construct('Required fields are blank: '.implode(', ', $fields).'.');
    }

    /**
     * @param non-empty-list<string> $fields
     */
    public static function named(array $fields): self
    {
        return new self($fields);
    }
}
