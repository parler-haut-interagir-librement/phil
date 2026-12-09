<?php

declare(strict_types=1);

namespace Phil\VerificationMarks\Event;

/**
 * Dispatched after a mark was issued, with identifiers only: the mark, the subject's key (`type:id`) and
 * the kind.
 */
final readonly class MarkIssued
{
    public function __construct(
        public string $mark,
        public string $subject,
        public string $kind,
    ) {
    }
}
