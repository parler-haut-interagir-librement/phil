<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain;

use DateTimeImmutable;
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Domain\Exception\InvalidSms;

/**
 * A text received: who sent it, what it says, when, and, when the provider gives them, the number it was sent to and
 * the provider's identifier, by which a text delivered twice is known.
 */
final readonly class InboundSms
{
    /**
     * The longest text read, in characters: a concatenated text of the longest networks allow fits well within it.
     */
    public const int MAX_LENGTH = 2000;

    public function __construct(
        public PhoneNumber $from,
        public string $body,
        public DateTimeImmutable $receivedAt,
        public ?string $to = null,
        public ?string $id = null,
    ) {
        if (!mb_check_encoding($body, 'UTF-8') || mb_strlen($body, 'UTF-8') > self::MAX_LENGTH) {
            throw InvalidSms::because(\sprintf('A text received is UTF-8 of %d characters at most.', self::MAX_LENGTH));
        }
    }

    /**
     * What tells this text from any other: the SHA-256 of the provider's identifier, or `null` without one. A digest has
     * one length and one case, whatever the identifier looks like.
     */
    public function digest(): ?string
    {
        return null === $this->id || '' === $this->id ? null : hash('sha256', $this->id);
    }
}
