<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain\Consent;

use DateTimeImmutable;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;

/**
 * A change of consent kept as proof: the address, whether consent was given or withdrawn, when, where it came from,
 * and its wording — for a consent given, the very request the customer agreed to, as CASL (s. 10(1)) asks it to be
 * shown: its purpose, who asks, and that consent can be withdrawn.
 */
final readonly class ConsentRecord
{
    /** The longest wording kept, in characters. */
    public const int MAX_WORDING = 2000;

    public function __construct(
        public EmailAddress $address,
        public bool $given,
        public DateTimeImmutable $at,
        public ConsentSource $source,
        public string $wording,
    ) {
        if ($given && ConsentSource::Unsubscribe === $source) {
            throw InvalidAbandonedCart::because('An unsubscribe link withdraws consent; it never gives it.');
        }

        if ('' === trim($wording) || !mb_check_encoding($wording, 'UTF-8') || mb_strlen($wording, 'UTF-8') > self::MAX_WORDING) {
            throw InvalidAbandonedCart::because(\sprintf('The wording of a consent record is UTF-8 text of 1 to %d characters.', self::MAX_WORDING));
        }
    }
}
