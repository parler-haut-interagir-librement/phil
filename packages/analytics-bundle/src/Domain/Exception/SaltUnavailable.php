<?php

declare(strict_types=1);

namespace Phil\AnalyticsBundle\Domain\Exception;

use RuntimeException;

/**
 * The salt of the client digest could not be kept: each request would draw its own, no digest would come twice, and the
 * limiter would let everything through. Nothing is collected until the store answers again.
 */
final class SaltUnavailable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The cache pool did not keep the salt of the client digest.');
    }
}
