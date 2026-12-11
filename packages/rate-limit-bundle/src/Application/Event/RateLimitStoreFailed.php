<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Application\Event;

/**
 * Dispatched when a limiter could not count a request because its storage failed, before the request is refused or
 * let through: to alert on it, since a limit that cannot count protects nothing.
 */
final readonly class RateLimitStoreFailed
{
    public function __construct(
        /** The name of the limiter whose storage failed. */
        public string $limiter,
        /** Whether the request was refused; false when it went through uncounted. */
        public bool $denied,
        /** The name of the request's route, when it has one. */
        public ?string $route = null,
        /** The name of the form whose submission was limited; null for a controller or a route. */
        public ?string $form = null,
    ) {
    }
}
