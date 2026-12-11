<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Fixture;

use Override;
use Phil\GalleryBundle\Application\Contract\EventParticipants;

final readonly class Participants implements EventParticipants
{
    /**
     * @param array<string, list<string>> $members by event
     */
    public function __construct(
        private array $members,
    ) {
    }

    #[Override]
    public function participates(string $eventId, string $member): bool
    {
        return \in_array($member, $this->members[$eventId] ?? [], true);
    }
}
