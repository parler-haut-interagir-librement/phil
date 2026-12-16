<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Event;

use Phil\InboundMailBundle\Domain\Outcome;
use Phil\InboundMailBundle\Domain\Reason;

/**
 * A received message was screened: its key, what became of it, its route and the reasons. It carries no address and
 * no content; the raw message is read from the store by its key.
 */
final readonly class InboundMailScreened
{
    /**
     * @param list<Reason> $reasons
     */
    public function __construct(
        public string $key,
        public Outcome $outcome,
        public ?string $route,
        public array $reasons,
    ) {
    }
}
