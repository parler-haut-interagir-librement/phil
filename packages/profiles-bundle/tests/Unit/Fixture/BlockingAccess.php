<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Fixture;

use Override;
use Phil\ProfilesBundle\Application\Contract\ProfileAccessInterface;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;

/**
 * Keeps the profiles of the owners given from the viewers given, and counts the questions.
 */
final class BlockingAccess implements ProfileAccessInterface
{
    public int $asked = 0;

    /**
     * @param array<string, list<string>> $blocks the viewers each owner keeps their profile from
     */
    public function __construct(
        private readonly array $blocks,
    ) {
    }

    #[Override]
    public function hides(string $owner, Viewer $viewer): bool
    {
        ++$this->asked;

        return \in_array($viewer->member, $this->blocks[$owner] ?? [], true);
    }
}
