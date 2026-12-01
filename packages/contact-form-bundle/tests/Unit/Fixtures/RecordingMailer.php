<?php

declare(strict_types=1);

namespace Phil\ContactFormBundle\Tests\Unit\Fixtures;

use DateTimeImmutable;
use Override;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\RateLimiter\RateLimit;

/**
 * A Mailer transport that keeps what it is given, or refuses it as a transport that is down, or as one past the limit
 * of its rate limiter until `limitedUntil`.
 */
final class RecordingMailer implements TransportInterface
{
    /** @var list<RawMessage> */
    public array $sent = [];

    public function __construct(
        private readonly bool $down = false,
        private readonly ?DateTimeImmutable $limitedUntil = null,
    ) {
    }

    #[Override]
    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        if ($this->limitedUntil instanceof DateTimeImmutable) {
            throw new RateLimitExceededException(new RateLimit(0, $this->limitedUntil, false, 10));
        }

        if ($this->down) {
            throw new TransportException('Connection refused.');
        }

        $this->sent[] = $message;

        return null;
    }

    #[Override]
    public function __toString(): string
    {
        return 'recording://';
    }
}
