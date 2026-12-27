<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\ValueObject;

use Phil\SpeakersBundle\Domain\Model\Slides;

/**
 * What an event removed leaves outside its tables: the talks to say removed, the files of slides to delete, the
 * personal links to close.
 */
final readonly class EventRemains
{
    /**
     * @param list<string> $talks       their identifiers
     * @param list<Slides> $slides
     * @param list<string> $invitations the identifiers of the invitations of `phil/access-links`
     */
    public function __construct(
        public array $talks,
        public array $slides,
        public array $invitations,
    ) {
    }
}
