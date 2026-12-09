<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Application\Port;

use Phil\CommerceQuickOrderBundle\Domain\ThrottledAction;
use Throwable;

/**
 * Holds the buyer to a rate before `QuickOrder` looks a paste or a scan up: each of their lines is a lookup in the
 * catalogue, which a script could repeat to read the catalogue or load the database. `Infrastructure\RateLimit\
 * RateLimitThrottle` counts against the limiters of `phil/rate-limit-bundle`.
 */
interface QuickOrderThrottle
{
    /**
     * Counts one action of the buyer, and refuses it past their rate.
     *
     * @throws Throwable the implementation's refusal, which the application answers, `429 Too Many Requests` for HTTP
     */
    public function hold(ThrottledAction $action): void;
}
