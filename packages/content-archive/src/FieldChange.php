<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

/**
 * One field that reads differently, with both values as they were given. Those of the body are UJO documents, which
 * `phil/text-diff` compares word by word.
 */
final readonly class FieldChange
{
    public function __construct(
        public string $field,
        public ChangeKind $kind,
        public mixed $before,
        public mixed $after,
        public bool $isBody = false,
    ) {
    }
}
