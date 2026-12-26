<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application;

use DateTimeImmutable;
use Phil\BookingBundle\Application\Contract\SessionLedger;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\BookingBundle\Domain\Repository\SessionPackageRepository;
use Phil\Money\Money;
use Psr\Clock\ClockInterface;

/**
 * Packages of sessions paid for in advance: sold once their order is paid, spent one session per appointment, a
 * session given back when its appointment is cancelled on time.
 */
final readonly class SessionPackages
{
    public function __construct(
        private SessionPackageRepository $packages,
        private SessionLedger $ledger,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Records a package once it is paid. Under a reference — an order's number and line —, a package is sold once: asked
     * again, the first one is returned. Of two calls at the same instant, the database refuses the second, which finds
     * the package when made again.
     *
     * @param list<string> $types the appointment types it pays for; every type when empty
     *
     * @throws InvalidDefinition when a value is out of bounds
     */
    public function sell(string $holder, int $sessions, Money $sessionValue, array $types = [], ?DateTimeImmutable $expiresAt = null, ?string $reference = null): SessionPackage
    {
        $sold = null === $reference ? null : $this->packages->byReference($reference);

        if ($sold instanceof SessionPackage) {
            return $sold;
        }

        $package = SessionPackage::sold($holder, $sessions, $sessionValue, $this->clock->now(), $types, $expiresAt, $reference);
        $this->ledger->open($package);

        return $package;
    }

    /**
     * The packages of a person that pay for a type now, a session left in each, the oldest first.
     *
     * @return list<SessionPackage>
     */
    public function usable(string $holder, string $type): array
    {
        $now = $this->clock->now();

        return array_values(array_filter(
            $this->packages->of($holder),
            fn (SessionPackage $package): bool => $package->covers($type) && !$package->hasExpired($now) && $this->ledger->left($package) > 0,
        ));
    }

    /**
     * Every package of a person, spent and expired ones included.
     *
     * @return list<SessionPackage>
     */
    public function of(string $holder): array
    {
        return $this->packages->of($holder);
    }

    public function left(SessionPackage $package): int
    {
        return $this->ledger->left($package);
    }

    /**
     * Spends one session on an appointment, once per reservation.
     *
     * @throws GuestRefused when the package is not this person's, not for this type, expired or spent
     */
    public function spend(string $package, string $holder, string $type, string $reservationId): void
    {
        $found = $this->packages->get($package);

        if (!$found instanceof SessionPackage || $found->holder !== $holder || !$found->covers($type) || $found->hasExpired($this->clock->now())) {
            throw GuestRefused::packageNotUsable();
        }

        $this->ledger->spend($found, $reservationId);
    }

    /**
     * Gives back the session an appointment spent, once, even after the package expired: it then stays unspent.
     */
    public function giveBack(string $package, string $reservationId): void
    {
        $found = $this->packages->get($package);

        if ($found instanceof SessionPackage) {
            $this->ledger->giveBack($found, $reservationId);
        }
    }
}
