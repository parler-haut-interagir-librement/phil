<?php

declare(strict_types=1);

namespace Phil\ReceiptEmail\Infrastructure\Messenger;

use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;

/**
 * Sends an email through a Mailer transport from a handler. A transport past the limit of its own rate limiter — the
 * `rate_limiter` of a Mailer transport — throws a `RecoverableMessageHandlingException` whose delay is the limiter's,
 * as Symfony Mailer's own handler does: Messenger tries the message again once the limiter allows it, whatever its
 * retry strategy.
 *
 * @internal
 */
final class TransportRateLimit
{
    public static function send(TransportInterface $transport, RawMessage $email): void
    {
        try {
            $transport->send($email);
        } catch (RateLimitExceededException $rateLimitExceededException) {
            $delay = (int) ceil(((float) $rateLimitExceededException->getRetryAfter()->format('U.u') - microtime(true)) * 1000);

            throw new RecoverableMessageHandlingException('The rate limit of the mail transport is exceeded.', 0, $rateLimitExceededException, max(0, $delay));
        }
    }
}
