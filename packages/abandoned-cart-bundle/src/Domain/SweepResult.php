<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain;

/**
 * What a sweep did, by order number: the carts reminded, those whose sender failed — never reminded again —, and those
 * no longer watched, with why. A sweep that found another one running did nothing: `ran` is false.
 */
final readonly class SweepResult
{
    /**
     * @param list<string>            $sent
     * @param list<string>            $failed
     * @param array<string, WatchEnd> $ended
     */
    public function __construct(
        public array $sent,
        public array $failed,
        public array $ended,
        public bool $ran = true,
    ) {
    }

    /**
     * The sweep that left the carts to the one already running.
     */
    public static function busy(): self
    {
        return new self([], [], [], false);
    }
}
