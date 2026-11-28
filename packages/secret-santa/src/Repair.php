<?php

declare(strict_types=1);

namespace Phil\SecretSanta;

/**
 * A draw after a withdrawal or a late arrival, and the givers whose receiver changed: the only people to tell.
 */
final readonly class Repair
{
    /**
     * @param list<string> $changedGivers in byte order; a late arrival is among them, a withdrawn participant never
     */
    public function __construct(
        public Draw $draw,
        public array $changedGivers,
    ) {
    }
}
