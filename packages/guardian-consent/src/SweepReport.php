<?php

declare(strict_types=1);

namespace Phil\GuardianConsent;

/**
 * What one sweep did: the requests erased unanswered, the members told of the handover, those who have no address to
 * be told at, and those whose notice failed. The last two are tried again by the next sweeps.
 */
final readonly class SweepReport
{
    /**
     * @param array<array-key, string> $handoverFailures the class of the exception, by member; never its message, which may
     *                                                   hold the member's address
     */
    public function __construct(
        public int $erasedRequests,
        public int $handoverNotices,
        public int $handoverWithoutAddress = 0,
        public array $handoverFailures = [],
    ) {
    }
}
