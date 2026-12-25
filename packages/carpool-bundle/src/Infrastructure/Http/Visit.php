<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Infrastructure\Http;

use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;

/**
 * A member on the pages of an event they take part in, or are of the team of.
 *
 * @internal
 */
final readonly class Visit
{
    public function __construct(
        public CarpoolEvent $event,
        public string $member,
        public bool $team,
    ) {
    }
}
