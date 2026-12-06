<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application;

use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Identifier;

/**
 * The work done outside a reader's request: the revisions of an erased account given to a stand-in member, so that the
 * history keeps its contents without naming the person. The service holds no state between calls.
 */
final readonly class WikiMaintenance
{
    /** The member the revisions of an erased account are given to, by default. */
    public const string STAND_IN = 'former-member';

    public function __construct(
        private WikiRepositoryInterface $repository,
        private string $standIn = self::STAND_IN,
    ) {
        Identifier::member($standIn);
    }

    /**
     * Gives every revision of the member to the stand-in, and returns how many changed.
     */
    public function forgetMember(string $member): int
    {
        return $this->repository->reassign(Identifier::member($member), $this->standIn);
    }
}
