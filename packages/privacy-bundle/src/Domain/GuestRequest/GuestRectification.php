<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Domain\GuestRequest;

use DateTimeImmutable;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;

/**
 * What a person without an account asks to correct, once their link proved the address: the person who answers the
 * requests reads it, corrects the modules concerned and replies to the address.
 *
 * The text is the person's own words and may name anything: it is handed over as written, never logged.
 */
final readonly class GuestRectification
{
    public const int MAX_CORRECTION_CHARACTERS = 2000;

    public string $correction;

    public function __construct(
        public string $requestId,
        public string $email,
        string $correction,
        public DateTimeImmutable $requestedAt,
        public DateTimeImmutable $confirmedAt,
    ) {
        $correction = trim($correction);

        if ('' === $correction || !mb_check_encoding($correction, 'UTF-8') || mb_strlen($correction, 'UTF-8') > self::MAX_CORRECTION_CHARACTERS) {
            throw InvalidPrivacyValue::because('A rectification says what is wrong and what it should say, in 1 to 2,000 characters.');
        }

        $this->correction = $correction;
    }
}
