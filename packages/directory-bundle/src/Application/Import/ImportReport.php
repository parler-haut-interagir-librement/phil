<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Import;

use Phil\ContentBundle\Domain\ValueObject\ContentReference;

/**
 * What an import did with each listing, by its key — a key in digits is an integer, as PHP keeps it.
 */
final readonly class ImportReport
{
    /**
     * @param array<array-key, ContentReference> $created
     * @param array<array-key, ContentReference> $known   those an earlier import created, left as they are
     * @param array<array-key, string>           $refused why each of the others was refused
     */
    public function __construct(
        public array $created,
        public array $known,
        public array $refused,
    ) {
    }
}
