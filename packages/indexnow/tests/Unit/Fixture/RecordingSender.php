<?php

declare(strict_types=1);

namespace Phil\Indexnow\Tests\Unit\Fixture;

use Override;
use Phil\Indexnow\Contract\SubmissionSender;
use Phil\Indexnow\Outcome;
use Phil\Indexnow\Submission;
use Phil\Indexnow\SubmissionResult;

/**
 * Keeps each submission and answers with the outcomes given, in turn, then with the last one.
 */
final class RecordingSender implements SubmissionSender
{
    /** @var list<Submission> */
    public array $sent = [];

    /** @var list<Outcome> */
    private array $outcomes;

    public function __construct(Outcome ...$outcomes)
    {
        $this->outcomes = array_values($outcomes);
    }

    #[Override]
    public function send(Submission $submission): SubmissionResult
    {
        $this->sent[] = $submission;
        $outcome = \count($this->outcomes) > 1 ? array_shift($this->outcomes) : ($this->outcomes[0] ?? Outcome::Accepted);

        return new SubmissionResult($submission->site->host, \count($submission->urls), $outcome, Outcome::Unreachable === $outcome ? null : 200);
    }
}
