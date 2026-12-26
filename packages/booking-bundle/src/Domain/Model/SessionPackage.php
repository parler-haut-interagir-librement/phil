<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\Money\Currency;
use Phil\Money\Money;
use Symfony\Component\Uid\Uuid;

/**
 * Sessions paid for in advance by one person — ten consultations —, each worth the same. What is left is not kept
 * here: it is a balance of the ledger, `SessionLedger`, so that the shop's liability counts it.
 *
 * Whether a package may expire is the law's, which each application checks where it sells: by default none does.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_booking_package_holder', columns: ['holder'])]
#[ORM\UniqueConstraint(name: 'phil_booking_package_reference', columns: ['reference'])]
final class SessionPackage
{
    public const string TABLE = 'phil_booking_package';

    public const int MAX_SESSIONS = 1_000;

    #[ORM\Column(name: 'claims')]
    private int $claims = 0;

    /**
     * @param list<string> $types
     */
    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'holder', length: 255)]
        public readonly string $holder,
        /** @var list<string> the appointment types it pays for; every type when empty */
        #[ORM\Column(name: 'types', type: 'json')]
        public readonly array $types,
        #[ORM\Column(name: 'sessions')]
        public readonly int $sessions,
        #[ORM\Column(name: 'session_value', type: 'bigint')]
        private readonly int $valueMinorUnits,
        #[ORM\Column(name: 'currency', length: 3, options: ['fixed' => true])]
        private readonly string $currencyCode,
        #[ORM\Column(name: 'bought_at', type: 'datetime_utc_immutable')]
        public readonly DateTimeImmutable $boughtAt,
        #[ORM\Column(name: 'expires_at', type: 'datetime_utc_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $expiresAt,
        #[ORM\Column(name: 'reference', length: 64, nullable: true)]
        public readonly ?string $reference,
    ) {
    }

    /**
     * @param list<string> $types     the appointment types it pays for; every type when empty
     * @param ?string      $reference what makes it sold once, such as an order's number and line
     *
     * @throws InvalidDefinition when a value is out of bounds
     */
    public static function sold(string $holder, int $sessions, Money $sessionValue, DateTimeImmutable $now, array $types = [], ?DateTimeImmutable $expiresAt = null, ?string $reference = null): self
    {
        if ('' === trim($holder) || \strlen($holder) > 255) {
            throw InvalidDefinition::because('The holder of a package is an identifier of 1 to 255 bytes.');
        }

        if ($sessions < 1 || $sessions > self::MAX_SESSIONS) {
            throw InvalidDefinition::because(\sprintf('A package has from 1 to %d sessions, not %d.', self::MAX_SESSIONS, $sessions));
        }

        if (!$sessionValue->isPositive()) {
            throw InvalidDefinition::because(\sprintf('A prepaid session is worth more than zero, not %s.', $sessionValue->toDecimal()));
        }

        if ($expiresAt instanceof DateTimeImmutable && $expiresAt <= $now) {
            throw InvalidDefinition::because('A package expires after it is sold.');
        }

        if (null !== $reference && ('' === $reference || \strlen($reference) > 64)) {
            throw InvalidDefinition::because('The reference of a package has from 1 to 64 bytes.');
        }

        return new self(Uuid::v7()->toRfc4122(), $holder, array_values(array_unique($types)), $sessions, $sessionValue->minorUnits, $sessionValue->currency->code, $now, $expiresAt, $reference);
    }

    public function sessionValue(): Money
    {
        return Money::of($this->valueMinorUnits, Currency::of($this->currencyCode));
    }

    public function covers(string $type): bool
    {
        return [] === $this->types || \in_array($type, $this->types, true);
    }

    public function hasExpired(DateTimeImmutable $now): bool
    {
        return $this->expiresAt instanceof DateTimeImmutable && $this->expiresAt <= $now;
    }

    /**
     * How many times its row was locked to move its balance.
     */
    public function claims(): int
    {
        return $this->claims;
    }
}
