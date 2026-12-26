<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Symfony\Component\Uid\Uuid;

/**
 * A private link to the page of one appointment type, good for so many bookings until it expires. Its address is
 * signed, so nothing kept here opens it. The uses are counted in the database, one conditional update each: two people
 * who book at once never share the last one. Its dates are not `readonly`: Doctrine reads the row again after each count,
 * and refuses to set such a property to another object.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_booking_link_expiry', columns: ['expires_at'])]
final class BookingLink
{
    public const string TABLE = 'phil_booking_link';

    public const int MAX_USES = 10_000;

    #[ORM\Column(name: 'uses')]
    private int $uses = 0;

    #[ORM\Column(name: 'revoked')]
    private bool $revoked = false;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'type', length: 64)]
        public readonly string $type,
        #[ORM\Column(name: 'max_uses')]
        public readonly int $maxUses,
        #[ORM\Column(name: 'expires_at', type: 'datetime_utc_immutable')]
        public private(set) DateTimeImmutable $expiresAt,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        public private(set) DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @throws InvalidDefinition when the uses are out of bounds or the expiry is past
     */
    public static function create(string $type, int $maxUses, DateTimeImmutable $expiresAt, DateTimeImmutable $now): self
    {
        if ($maxUses < 1 || $maxUses > self::MAX_USES) {
            throw InvalidDefinition::because(\sprintf('A private link is good for 1 to %d bookings, not %d.', self::MAX_USES, $maxUses));
        }

        if ($expiresAt <= $now) {
            throw InvalidDefinition::because('A private link expires after it is made.');
        }

        return new self(Uuid::v7()->toRfc4122(), $type, $maxUses, $expiresAt, $now);
    }

    public function uses(): int
    {
        return $this->uses;
    }

    public function isRevoked(): bool
    {
        return $this->revoked;
    }

    public function revoke(): void
    {
        $this->revoked = true;
    }

    public function isUsable(DateTimeImmutable $now): bool
    {
        return !$this->revoked && $this->uses < $this->maxUses && $now < $this->expiresAt;
    }
}
