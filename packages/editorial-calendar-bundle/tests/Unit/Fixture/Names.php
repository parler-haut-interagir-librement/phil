<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Fixture;

use Override;
use Phil\EditorialCalendar\AuthorId;
use Phil\EditorialCalendarBundle\Application\Contract\AuthorDirectory;
use Phil\EditorialCalendarBundle\Application\Contract\ContentLibrary;
use Phil\Resource\ResourceReference;

/**
 * The names and the addresses a test gives.
 */
final readonly class Names implements AuthorDirectory, ContentLibrary
{
    /**
     * @param array<string, string> $authors   by identifier
     * @param array<string, string> $titles    by reference
     * @param array<string, string> $addresses by reference
     */
    public function __construct(
        private array $authors = [],
        private array $titles = [],
        private array $addresses = [],
    ) {
    }

    #[Override]
    public function name(AuthorId $author): ?string
    {
        return $this->authors[$author->value] ?? null;
    }

    #[Override]
    public function choices(): array
    {
        return $this->authors;
    }

    #[Override]
    public function title(ResourceReference $content): ?string
    {
        return $this->titles[$content->toString()] ?? null;
    }

    #[Override]
    public function address(ResourceReference $content): ?string
    {
        return $this->addresses[$content->toString()] ?? null;
    }
}
