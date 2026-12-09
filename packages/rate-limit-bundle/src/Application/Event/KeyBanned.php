<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Application\Event;

/**
 * Dispatched when a key passes the penalty limit and is banned: to log it, alert on it or block it further upstream.
 *
 * It carries no address and no identifier in clear: the key is the hash the penalty limiter counted under.
 */
final readonly class KeyBanned
{
    public function __construct(
        /** The name of the limiter that counted the refusals. */
        public string $limiter,
        /** The key banned. */
        public string $key,
        /** How long the ban lasts. */
        public int $seconds,
        /** The name of the route of the refusal that banned the key, when it has one. */
        public ?string $route = null,
    ) {
    }
}
