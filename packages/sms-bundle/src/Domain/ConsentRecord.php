<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Domain;

use DateTimeImmutable;
use Phil\SmsBundle\Domain\Exception\InvalidSms;

/**
 * A change of consent kept as proof: the number, in E.164, what it became, when, where it came from, and its evidence —
 * the message texted, the identifier of the provider's report, or what the application wrote. A message texted also
 * leaves the digest of its identifier and when it was sent, by which one delivered again, or late, is known.
 */
final readonly class ConsentRecord
{
    /**
     * The longest evidence kept, in characters.
     */
    public const int MAX_EVIDENCE = 2000;

    /**
     * @param ?string $messageDigest what `InboundSms::digest()` gives
     */
    public function __construct(
        public string $phone,
        public ConsentStatus $status,
        public DateTimeImmutable $at,
        public ConsentSource $source,
        public string $evidence,
        public ?string $messageDigest = null,
        public ?DateTimeImmutable $messageAt = null,
    ) {
        if (1 !== preg_match('/^\+[1-9]\d{1,17}\z/', $phone)) {
            throw InvalidSms::because('A consent record names a number in E.164.');
        }

        if (!mb_check_encoding($evidence, 'UTF-8') || mb_strlen($evidence, 'UTF-8') > self::MAX_EVIDENCE) {
            throw InvalidSms::because(\sprintf('The evidence of a consent record is UTF-8 of %d characters at most.', self::MAX_EVIDENCE));
        }

        if (null !== $messageDigest && 1 !== preg_match('/^[0-9a-f]{64}\z/', $messageDigest)) {
            throw InvalidSms::because('A consent record names a message by a SHA-256 digest.');
        }
    }
}
