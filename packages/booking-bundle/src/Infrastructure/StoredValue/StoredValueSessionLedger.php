<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Infrastructure\StoredValue;

use Closure;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\BookingBundle\Application\Contract\SessionLedger;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\CommerceStoredValueBundle\Domain\Instrument\MovementKind;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\Model\Movement;
use Phil\CommerceStoredValueBundle\Domain\Repository\InstrumentRepository;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * The balance of a package as a store credit of `phil/commerce-stored-value-bundle` opened for the package itself, not
 * for its holder: it cannot pay an order, and the shop's report of what it owes counts it.
 *
 * Each move runs in a transaction that first updates the package's row: two appointments booked at once spend its
 * last session one after the other. A session is spent once, and given back once, per reservation; a
 * credit the shop voided takes none back.
 */
final readonly class StoredValueSessionLedger implements SessionLedger
{
    /** What the holder of the store credit of a package starts with; its identifier follows. */
    public const string HOLDER = 'phil-booking-package:';

    public const string ORDER = 'phil-booking';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private InstrumentRepository $instruments,
        private ClockInterface $clock,
    ) {
    }

    #[Override]
    public function open(SessionPackage $package): void
    {
        $value = $package->sessionValue();
        $now = $this->clock->now();
        $credit = Instrument::storeCredit(self::HOLDER.$package->id, $value->currency, $now);
        $granted = $credit->credit(MovementKind::Granted, $value->multiply($package->sessions), $now, $package->reference, idempotencyKey: 'sold');

        $this->entityManager->persist($package);
        $this->instruments->addInstrument($credit);
        $this->instruments->addMovement($granted);

        $this->entityManager->flush();
    }

    #[Override]
    public function spend(SessionPackage $package, string $reservationId): void
    {
        $this->exclusively($package, function (Instrument $credit) use ($package, $reservationId): void {
            if ($this->instruments->redemptionOf($reservationId) instanceof Movement) {
                return;
            }

            if ($package->sessionValue()->isGreaterThan($credit->balance)) {
                throw GuestRefused::packageSpent();
            }

            $this->instruments->addMovement($credit->redeem($package->sessionValue(), $this->clock->now(), self::ORDER, $reservationId));
        });
    }

    #[Override]
    public function giveBack(SessionPackage $package, string $reservationId): void
    {
        $this->exclusively($package, function (Instrument $credit) use ($package, $reservationId): void {
            $spent = $this->instruments->redemptionOf($reservationId);
            $key = 'back-'.$reservationId;

            if (!$credit->isActive() || !$spent instanceof Movement || $spent->instrument !== $credit->id || $this->instruments->movementUnderKey($credit->id, $key) instanceof Movement) {
                return;
            }

            $this->instruments->addMovement($credit->credit(MovementKind::Restored, $package->sessionValue(), $this->clock->now(), self::ORDER, $reservationId, idempotencyKey: $key));
        });
    }

    #[Override]
    public function left(SessionPackage $package): int
    {
        $credit = $this->credit($package);

        return $credit instanceof Instrument && $credit->isActive() ? intdiv($credit->balance->minorUnits, $package->sessionValue()->minorUnits) : 0;
    }

    /**
     * Runs the work on the credit of a package, read again under the lock of the package's row. A refusal rolls back and
     * leaves the entity manager open.
     *
     * @param Closure(Instrument): void $work
     */
    private function exclusively(SessionPackage $package, Closure $work): void
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            $connection->executeStatement('UPDATE '.SessionPackage::TABLE.' SET claims = claims + 1 WHERE id = ?', [$package->id]);
            $work($this->fresh($package));
            $this->entityManager->flush();
        } catch (Throwable $throwable) {
            $connection->rollBack();

            throw $throwable;
        }

        $connection->commit();
    }

    /**
     * The credit as its row is now. The entity manager may hold one read before the lock, and `refresh()` fails on the
     * readonly dates of an `Instrument`: that one is let go, and read anew.
     */
    private function fresh(SessionPackage $package): Instrument
    {
        $known = $this->credit($package);

        if ($known instanceof Instrument) {
            $this->entityManager->detach($known);
        }

        return $this->credit($package) ?? throw GuestRefused::packageNotUsable();
    }

    /**
     * @phpstan-impure
     */
    private function credit(SessionPackage $package): ?Instrument
    {
        return $this->instruments->findStoreCredit(self::HOLDER.$package->id, $package->sessionValue()->currency->code);
    }
}
