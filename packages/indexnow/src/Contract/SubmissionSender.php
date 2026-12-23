<?php

declare(strict_types=1);

namespace Phil\Indexnow\Contract;

use Phil\Indexnow\Submission;
use Phil\Indexnow\SubmissionResult;

/**
 * Sends a submission to an IndexNow endpoint. `HttpSubmissionSender` sends it over Symfony's HTTP client; a test sends
 * it nowhere and keeps it.
 */
interface SubmissionSender
{
    /**
     * Sends the submission and tells what the endpoint answered; never throws for an answer or an unreachable
     * endpoint, which are outcomes.
     */
    public function send(Submission $submission): SubmissionResult;
}
