<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Application\Exception;

use Phil\RateLimitBundle\Domain\Exception\RateLimitException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

/**
 * A request refused because the storage of its limiter failed: `503 Service Unavailable`, with `Retry-After`. The client
 * did nothing wrong, which a `429` would tell it, and tell what watches the refusals.
 */
final class RateLimitUnavailable extends ServiceUnavailableHttpException implements RateLimitException
{
    /**
     * @param string $limiter    the name of the limiter whose storage failed
     * @param int    $retryAfter the seconds the client is asked to wait
     */
    public function __construct(
        public readonly string $limiter,
        public readonly int $retryAfter,
        ?Throwable $previous = null,
    ) {
        parent::__construct($retryAfter, 'The rate limit cannot count the request.', $previous);
    }
}
