<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Application\Event;

use Phil\ContentBundle\Domain\ValueObject\ContentReference;

/**
 * An administrator refused the draft of a listing and said why: dispatched once it is written, for the application to
 * tell its author and its editors. The reason is read from `Directory::refusal()`.
 */
final readonly class DraftRefused
{
    public function __construct(
        public ContentReference $listing,
        public string $locale,
    ) {
    }
}
