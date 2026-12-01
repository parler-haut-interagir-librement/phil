<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Infrastructure\Messenger;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;

/**
 * Sends an email through the Mailer from a handler. A transport past the limit of its own rate limiter — the
 * `rate_limiter` of a Mailer transport — throws a `RecoverableMessageHandlingException` whose delay is the limiter's:
 * Messenger tries the message again once the limiter allows it, whatever its retry strategy.
 *
 * The Mailer reaches the transport at once when `SendEmailMessage` is not routed: without a bus, the limiter's
 * exception comes as it is; with one, Mailer's own handler has made it a `RecoverableMessageHandlingException`, which
 * comes inside a `HandlerFailedException` and is thrown on its own here, since Messenger reads a recoverable exception
 * only one level down.
 *
 * @internal
 */
final class MailerRateLimit
{
    public static function send(MailerInterface $mailer, RawMessage $email): void
    {
        try {
            $mailer->send($email);
        } catch (RateLimitExceededException $rateLimitExceeded) {
            $delay = (int) ceil(((float) $rateLimitExceeded->getRetryAfter()->format('U.u') - microtime(true)) * 1000);

            throw new RecoverableMessageHandlingException('The rate limit of the mail transport is exceeded.', 0, $rateLimitExceeded, max(0, $delay));
        } catch (HandlerFailedException $handlerFailed) {
            foreach ($handlerFailed->getWrappedExceptions(RecoverableMessageHandlingException::class) as $recoverable) {
                if ($recoverable->getPrevious() instanceof RateLimitExceededException) {
                    throw $recoverable;
                }
            }

            throw $handlerFailed;
        }
    }
}
