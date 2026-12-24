<?php

declare(strict_types=1);

namespace Phil\Indexnow;

/**
 * What became of one submission: its host, how many addresses it held, what the endpoint answered and its status code,
 * none when it could not be reached. Nothing of a visitor: it is what the log keeps.
 */
final readonly class SubmissionResult
{
    public function __construct(
        public string $host,
        public int $urlCount,
        public Outcome $outcome,
        public ?int $status = null,
    ) {
    }
}
