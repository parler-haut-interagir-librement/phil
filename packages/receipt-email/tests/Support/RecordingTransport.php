<?php

declare(strict_types=1);

namespace Phil\ReceiptEmail\Tests\Support;

use DateTimeImmutable;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\RateLimiter\RateLimit;

/**
 * A Mailer transport that keeps what it is given; with `limitedUntil`, it is past the limit of its rate limiter until
 * then, once, as a transport given `rate_limiter` is.
 */
final class RecordingTransport implements TransportInterface
{
    /** @var list<Email> */
    private array $sent = [];

    public ?DateTimeImmutable $limitedUntil = null;

    public function send(RawMessage $message, ?Envelope $envelope = null): null
    {
        if ($this->limitedUntil instanceof DateTimeImmutable) {
            $retryAfter = $this->limitedUntil;
            $this->limitedUntil = null;

            throw new RateLimitExceededException(new RateLimit(0, $retryAfter, false, 10));
        }

        \assert($message instanceof Email);
        $this->sent[] = $message;

        return null;
    }

    /**
     * @return list<Email>
     */
    public function sent(): array
    {
        return $this->sent;
    }

    public function __toString(): string
    {
        return 'recording://';
    }
}
