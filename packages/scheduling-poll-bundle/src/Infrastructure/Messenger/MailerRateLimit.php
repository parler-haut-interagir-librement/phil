<?php

declare(strict_types=1);

namespace Phil\SchedulingPollBundle\Infrastructure\Messenger;

use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Throwable;

/**
 * What a handler throws for a failure of the Mailer. A transport past the limit of its own rate limiter — the
 * `rate_limiter` of a Mailer transport — becomes a `RecoverableMessageHandlingException` whose delay is the limiter's:
 * Messenger tries the message again once the limiter allows it, whatever its retry strategy.
 *
 * The Mailer reaches the transport at once when `SendEmailMessage` is not routed: without a bus, the limiter's
 * exception comes as it is; with one, Mailer's own handler has made it a `RecoverableMessageHandlingException`, which
 * comes inside a `HandlerFailedException` and is given on its own here, since Messenger reads a recoverable exception
 * only one level down. Any other failure is given as it came.
 *
 * @internal
 */
final class MailerRateLimit
{
    public static function failure(Throwable $failure): Throwable
    {
        if ($failure instanceof RateLimitExceededException) {
            $delay = (int) ceil(((float) $failure->getRetryAfter()->format('U.u') - microtime(true)) * 1000);

            return new RecoverableMessageHandlingException('The rate limit of the mail transport is exceeded.', 0, $failure, max(0, $delay));
        }

        if ($failure instanceof HandlerFailedException) {
            foreach ($failure->getWrappedExceptions(RecoverableMessageHandlingException::class) as $recoverable) {
                if ($recoverable->getPrevious() instanceof RateLimitExceededException) {
                    return $recoverable;
                }
            }
        }

        return $failure;
    }
}
