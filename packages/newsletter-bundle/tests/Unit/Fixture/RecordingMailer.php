<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use Override;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\RateLimiter\RateLimit;
use Throwable;

/**
 * A Mailer transport that keeps the messages, and fails as many times as it is told first; with `limitedUntil`, it is
 * past the limit of its rate limiter until then, once, as a transport given `rate_limiter` is.
 */
final class RecordingMailer implements TransportInterface
{
    /** @var list<Email> */
    public array $sent = [];

    public int $failures = 0;

    public ?DateTimeImmutable $limitedUntil = null;

    /** What the transport throws at the next message, in place of sending it. */
    public ?Throwable $failure = null;

    /** What happens elsewhere while the transport is asked. */
    public ?Closure $meanwhile = null;

    #[Override]
    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        if ($this->limitedUntil instanceof DateTimeImmutable) {
            $retryAfter = $this->limitedUntil;
            $this->limitedUntil = null;

            throw new RateLimitExceededException(new RateLimit(0, $retryAfter, false, 10));
        }

        if ($this->failures > 0) {
            --$this->failures;

            throw new TransportException('The transport is down.');
        }

        if ($this->failure instanceof Throwable) {
            [$failure, $this->failure] = [$this->failure, null];

            throw $failure;
        }

        if ($this->meanwhile instanceof Closure) {
            ($this->meanwhile)();
        }

        \assert($message instanceof Email);
        $this->sent[] = $message;

        return null;
    }

    #[Override]
    public function __toString(): string
    {
        return 'recording://';
    }
}
