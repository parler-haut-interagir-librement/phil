<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

/**
 * The answer to a received message: what became of it, under which key, by which route, and why.
 */
final readonly class Receipt
{
    /**
     * @param list<Reason> $reasons
     */
    public function __construct(
        public Outcome $outcome,
        public string $key,
        public ?string $route = null,
        public array $reasons = [],
    ) {
    }
}
