<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Application;

use DateTimeImmutable;

/**
 * What a person says of an item.
 */
final readonly class ItemInput
{
    /**
     * @param string                 $author    a stable identifier, never an email address
     * @param string|null            $content   the content as `kind:identifier`, or null while it does not exist
     * @param DateTimeImmutable|null $publishAt ignored for an item of a batch, which has the moment of its batch
     */
    public function __construct(
        public string $title,
        public string $locale,
        public string $author,
        public ?string $content = null,
        public ?DateTimeImmutable $publishAt = null,
        public ?string $section = null,
    ) {
    }
}
