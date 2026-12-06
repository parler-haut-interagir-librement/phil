<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Unit\Fixture;

use Override;
use Phil\BookmarksBundle\Application\Contract\TargetPolicyInterface;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

/**
 * A policy of the tests: the targets listed as private are bookmarked and seen by the members named for them only.
 */
final class RulesPolicy implements TargetPolicyInterface
{
    /** @var array<string, list<string>> the members allowed, by target key */
    public array $private = [];

    #[Override]
    public function canBookmark(string $member, Target $target): bool
    {
        return $this->allows($member, $target);
    }

    #[Override]
    public function canSee(?string $viewer, Target $target): bool
    {
        return $this->allows($viewer, $target);
    }

    private function allows(?string $member, Target $target): bool
    {
        return !isset($this->private[$target->key()]) || \in_array($member, $this->private[$target->key()], true);
    }
}
