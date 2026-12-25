<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Application;

use Phil\ElectionsBundle\Domain\Identifier;

/**
 * The upkeep of the elections: an erased member forgotten. The elections they created pass to the stand-in; their
 * candidacies pass to it too, each followed by the identifier of the candidacy, under its name, without their statements or their answers, keeping their state, so that
 * a published result still adds up. The ballots stay in phil/poll-bundle, which forgets its voters on its own terms.
 */
final readonly class ElectionMaintenance
{
    public const string STAND_IN = 'deleted-member';

    public const string STAND_IN_NAME = 'Former member';

    public function __construct(
        private ElectionDesk $desk,
        private string $standIn = self::STAND_IN,
        private string $standInName = self::STAND_IN_NAME,
    ) {
    }

    /**
     * Forgets an erased member; returns how many elections and candidacies changed.
     */
    public function forget(string $member): int
    {
        return $this->desk->repository->forget(Identifier::member($member), Identifier::member($this->standIn), Identifier::name($this->standInName));
    }
}
