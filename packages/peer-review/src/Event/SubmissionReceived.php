<?php

declare(strict_types=1);

namespace Phil\PeerReview\Event;

/**
 * An author handed in a work, or handed it in again. Identifiers only.
 */
final readonly class SubmissionReceived
{
    public function __construct(
        public string $activity,
        public string $submission,
        public string $author,
    ) {
    }
}
