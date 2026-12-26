<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Fixture;

use Override;
use Phil\CuratedListsBundle\Application\Contract\MemberFinderInterface;

/**
 * Finds a member by the name before their identifier, and keeps what it was asked.
 */
final class Finder implements MemberFinderInterface
{
    /** @var list<array{string, string}> */
    public array $asked = [];

    /**
     * @param array<string, string> $members identifiers by name
     */
    public function __construct(
        private readonly array $members,
    ) {
    }

    #[Override]
    public function find(string $name, string $viewer): ?string
    {
        $this->asked[] = [$name, $viewer];

        return $this->members[$name] ?? null;
    }
}
