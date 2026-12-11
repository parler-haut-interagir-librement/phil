<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

use DateTimeImmutable;
use Phil\Listings\MemberId;

/**
 * What a member's QR code offers: their contact, until it expires. The application layer writes it as a signed
 * address, so that nobody makes a code in another member's name, and short-lived, so that a photographed code soon
 * stops working.
 */
final readonly class ContactCode
{
    private function __construct(
        public MemberId $member,
        public DateTimeImmutable $expiresAt,
    ) {
    }

    public static function offeredBy(MemberId $member, DateTimeImmutable $expiresAt): self
    {
        return new self($member, $expiresAt);
    }
}
