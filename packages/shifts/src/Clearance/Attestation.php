<?php

declare(strict_types=1);

namespace Phil\Shifts\Clearance;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Shift\Identifier;
use Phil\Shifts\Shift\Shift;

/**
 * A volunteer holds an attestation of a kind — first aid, food handling — from the instant it was issued to the
 * instant it expires. Neither the document nor its number is kept: a coordinator saw it, and that is all a shift
 * needs. The instants are kept in UTC.
 */
final readonly class Attestation
{
    public DateTimeImmutable $issuedAt;

    public DateTimeImmutable $expiresAt;

    /**
     * @throws InvalidShift when the volunteer or the kind is not an identifier, or the attestation expires before it is
     *                      issued
     */
    public function __construct(
        public string $volunteer,
        public string $kind,
        DateTimeImmutable $issuedAt,
        DateTimeImmutable $expiresAt,
    ) {
        Identifier::volunteer($volunteer);
        Requirements::kind($kind);
        $this->issuedAt = $issuedAt->setTimezone(new DateTimeZone('UTC'));
        $this->expiresAt = $expiresAt->setTimezone(new DateTimeZone('UTC'));

        if ($this->expiresAt <= $this->issuedAt) {
            throw InvalidShift::because('An attestation expires after it is issued.');
        }
    }

    /**
     * Whether the attestation holds for the whole shift: issued by its start, not expired before its end.
     */
    public function covers(Shift $shift): bool
    {
        return $this->issuedAt <= $shift->startsAt && $this->expiresAt >= $shift->endsAt;
    }
}
