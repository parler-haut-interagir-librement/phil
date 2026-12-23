<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application\Handler;

use Phil\NotificationsBundle\Application\Digests;
use Phil\NotificationsBundle\Application\Message\SendDigest;
use Phil\NotificationsBundle\Application\Message\SendDigests;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;

/**
 * Handles the digest messages: the sweep of one frequency, and one recipient's digest.
 *
 * A Mailer transport past the limit of its own rate limiter throws a `RecoverableMessageHandlingException` whose delay
 * is the limiter's, as Symfony Mailer's own handler does: Messenger tries the message again once the limiter allows it,
 * whatever its retry strategy. A sweep tried again sends no digest twice, since each digest sent is marked.
 */
final readonly class DigestHandler
{
    public function __construct(
        private Digests $digests,
    ) {
    }

    public function sweep(SendDigests $message): void
    {
        try {
            $this->digests->sweep($message->frequency, $message->since);
        } catch (RateLimitExceededException $rateLimitExceededException) {
            throw $this->later($rateLimitExceededException);
        }
    }

    public function send(SendDigest $message): void
    {
        try {
            $this->digests->send($message->recipient, $message->frequency, $message->since);
        } catch (RateLimitExceededException $rateLimitExceededException) {
            throw $this->later($rateLimitExceededException);
        }
    }

    private function later(RateLimitExceededException $rateLimitExceeded): RecoverableMessageHandlingException
    {
        $delay = (int) ceil(((float) $rateLimitExceeded->getRetryAfter()->format('U.u') - microtime(true)) * 1000);

        return new RecoverableMessageHandlingException('The rate limit of the mail transport is exceeded.', 0, $rateLimitExceeded, max(0, $delay));
    }
}
