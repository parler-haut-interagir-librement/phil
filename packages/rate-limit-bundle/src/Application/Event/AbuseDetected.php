<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Application\Event;

/**
 * Dispatched for every abuse a package reports through `AbuseReporter`, before any deduplication: to count it, alert on
 * it or block it further upstream. The `abuse` log channel receives the same report, once per window.
 *
 * It carries no address in clear: the client is the anonymized network of the address, or null.
 */
final readonly class AbuseDetected
{
    public function __construct(
        /** What was detected, as "<package>.<what>", such as `rate_limit.refused` or `bot_detection.robot_verdict`. */
        public string $kind,
        /** The client's network, such as `203.0.113.0` or `2001:db8:1::`; null without `phil/ip-anonymizer` or without a request. */
        public ?string $client = null,
        /** The name of the request's route, when it has one. */
        public ?string $route = null,
        /**
         * What the reporting package adds, never a personal datum.
         *
         * @var array<string, scalar|null>
         */
        public array $details = [],
    ) {
    }
}
