<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Application;

use Closure;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Application\SessionPackages;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineSessionPackageRepository;
use Phil\BookingBundle\Infrastructure\StoredValue\StoredValueSessionLedger;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\CommerceStoredValueBundle\Domain\Instrument\MovementKind;
use Phil\CommerceStoredValueBundle\Domain\Model\Instrument;
use Phil\CommerceStoredValueBundle\Domain\Model\Movement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SessionPackages::class)]
#[CoversClass(SessionPackage::class)]
#[CoversClass(StoredValueSessionLedger::class)]
#[CoversClass(DoctrineSessionPackageRepository::class)]
final class SessionPackagesTest extends TestCase
{
    private World $world;

    protected function setUp(): void
    {
        $this->world = new World();
    }

    public function testAPackageIsSoldOnceUnderAReference(): void
    {
        $sold = $this->world->packages->sell('user-1', 10, World::dollars('60.00'), ['consultation', 'consultation', 'coaching'], World::at('2028-03-01 00:00'), 'order-1042-1');
        $again = $this->world->packages->sell('user-1', 10, World::dollars('60.00'), reference: 'order-1042-1');

        self::assertSame($sold, $again);
        $this->world->entityManager->clear();
        [$read] = $this->world->packages->of('user-1');
        self::assertSame([$sold->id, 'user-1', ['consultation', 'coaching'], 10, 'order-1042-1', 0], [$read->id, $read->holder, $read->types, $read->sessions, $read->reference, $read->claims()]);
        self::assertEquals([World::dollars('60.00'), $this->world->clock->now(), World::at('2028-03-01 00:00')], [$read->sessionValue(), $read->boughtAt, $read->expiresAt]);
        self::assertSame(10, $this->world->packages->left($read));

        $credit = $this->credit($read);
        self::assertEquals(World::dollars('600.00'), $credit->balance);
        self::assertSame([[MovementKind::Granted, 'order-1042-1']], array_map(static fn (Movement $movement): array => [$movement->kind, $movement->orderNumber], $this->world->credits->movementsOf($credit->id)));
    }

    public function testPackagesWithoutAReferenceAreSoldEachTime(): void
    {
        $first = $this->world->packages->sell('user-1', 1, World::dollars('60.00'));
        $second = $this->world->packages->sell('user-1', 1, World::dollars('60.00'));
        $this->world->packages->sell('user-2', 1, World::dollars('60.00'));

        self::assertSame([$first, $second], $this->world->packages->of('user-1'));
    }

    public function testASessionIsSpentOnceAndGivenBackOncePerReservation(): void
    {
        $package = $this->world->packages->sell('user-1', 2, World::dollars('60.00'));
        $this->world->packages->spend($package->id, 'user-1', 'consultation', 'r-1');
        $this->world->packages->spend($package->id, 'user-1', 'consultation', 'r-1');
        self::assertSame(1, $this->world->packages->left($package));

        $this->world->packages->giveBack($package->id, 'r-2');
        $this->world->packages->giveBack('unknown', 'r-1');
        self::assertSame(1, $this->world->packages->left($package));

        $this->world->packages->giveBack($package->id, 'r-1');
        $this->world->packages->giveBack($package->id, 'r-1');
        self::assertSame(2, $this->world->packages->left($package));
        self::assertSame(
            [[MovementKind::Granted, null, null], [MovementKind::Redeemed, 'phil-booking', 'r-1'], [MovementKind::Restored, 'phil-booking', 'r-1']],
            array_map(static fn (Movement $movement): array => [$movement->kind, $movement->orderNumber, $movement->payment], $this->world->credits->movementsOf($this->credit($package)->id)),
        );
        self::assertEquals(5, $this->world->entityManager->getConnection()->fetchOne('SELECT claims FROM phil_booking_package'));
        self::assertSame(['back-r-1'], $this->world->entityManager->getConnection()->fetchFirstColumn("SELECT idempotency_key FROM phil_commerce_stored_value_movement WHERE kind = 'restored'"));

        foreach (['r-3', 'r-4'] as $reservation) {
            $this->world->packages->spend($package->id, 'user-1', 'consultation', $reservation);
            $this->world->packages->giveBack($package->id, $reservation);
        }

        self::assertSame(2, $this->world->packages->left($package));
    }

    public function testAMoveReadsTheBalanceOfNow(): void
    {
        $package = $this->world->packages->sell('user-1', 2, World::dollars('60.00'));
        self::assertSame(2, $this->world->packages->left($package));
        // Another process spent one session after this one read the credit.
        $this->world->entityManager->getConnection()->executeStatement('UPDATE phil_commerce_stored_value_instrument SET balance = balance - 6000');

        $this->world->packages->spend($package->id, 'user-1', 'consultation', 'r-1');
        self::assertSame(0, $this->world->packages->left($package));
        $this->assertGuestRefused('package_spent', fn () => $this->world->packages->spend($package->id, 'user-1', 'consultation', 'r-2'));
        self::assertTrue($this->world->entityManager->isOpen());
        self::assertFalse($this->world->entityManager->getConnection()->isTransactionActive());
    }

    public function testASessionOfAnotherPackageIsNotGivenBack(): void
    {
        $spent = $this->world->packages->sell('user-1', 2, World::dollars('60.00'));
        $other = $this->world->packages->sell('user-1', 2, World::dollars('60.00'));
        $this->world->packages->spend($spent->id, 'user-1', 'consultation', 'r-1');
        $this->world->packages->giveBack($other->id, 'r-1');

        self::assertSame([1, 2], [$this->world->packages->left($spent), $this->world->packages->left($other)]);
    }

    public function testAVoidedCreditPaysNothingAndTakesNothingBack(): void
    {
        $package = $this->world->packages->sell('user-1', 2, World::dollars('60.00'));
        $this->world->packages->spend($package->id, 'user-1', 'consultation', 'r-1');
        $credit = $this->credit($package);
        $movement = $credit->void($this->world->clock->now());
        $this->world->credits->addMovement($movement);
        $this->world->entityManager->flush();

        $this->world->packages->giveBack($package->id, 'r-1');
        self::assertSame(0, $this->world->packages->left($package));
        self::assertSame([], $this->world->packages->usable('user-1', 'consultation'));
        $this->assertGuestRefused('package_spent', fn () => $this->world->packages->spend($package->id, 'user-1', 'consultation', 'r-2'));
    }

    public function testAPackageWithoutItsCreditIsNotUsable(): void
    {
        $package = $this->world->packages->sell('user-1', 2, World::dollars('60.00'));
        $this->world->entityManager->getConnection()->executeStatement('DELETE FROM phil_commerce_stored_value_movement');
        $this->world->entityManager->getConnection()->executeStatement('DELETE FROM phil_commerce_stored_value_instrument');
        $this->world->entityManager->clear();

        self::assertSame(0, $this->world->packages->left($package));
        $this->assertGuestRefused('package', fn () => $this->world->packages->spend($package->id, 'user-1', 'consultation', 'r-1'));
    }

    public function testOnlyThePackagesThatPayForATypeNowAreUsable(): void
    {
        $all = $this->world->packages->sell('user-1', 1, World::dollars('60.00'));
        $this->world->packages->sell('user-1', 1, World::dollars('60.00'), ['coaching']);
        $this->world->packages->sell('user-1', 1, World::dollars('60.00'), expiresAt: World::at('2027-03-01 08:00'));

        $spent = $this->world->packages->sell('user-1', 1, World::dollars('60.00'));
        $this->world->packages->spend($spent->id, 'user-1', 'consultation', 'r-1');
        $last = $this->world->packages->sell('user-1', 1, World::dollars('60.00'), ['consultation']);
        self::assertCount(3, $this->world->packages->usable('user-1', 'consultation'));

        $this->world->travel('2027-03-01 08:00');
        self::assertSame([$all, $last], $this->world->packages->usable('user-1', 'consultation'));
        self::assertSame([], $this->world->packages->usable('user-2', 'consultation'));
        self::assertCount(5, $this->world->packages->of('user-1'));
    }

    public function testAnExpiredPackagePaysNothingButTakesItsSessionBack(): void
    {
        $package = $this->world->packages->sell('user-1', 2, World::dollars('60.00'), expiresAt: World::at('2027-03-01 08:00'));
        $this->world->packages->spend($package->id, 'user-1', 'consultation', 'r-1');
        $this->world->travel('2027-03-01 08:00');

        $this->assertGuestRefused('package', fn () => $this->world->packages->spend($package->id, 'user-1', 'consultation', 'r-2'));
        $this->world->packages->giveBack($package->id, 'r-1');
        self::assertSame(2, $this->world->packages->left($package));
    }

    public function testAPackageOfAnotherTypeOrPersonPaysNothing(): void
    {
        $package = $this->world->packages->sell('user-1', 2, World::dollars('60.00'), ['coaching']);

        $this->assertGuestRefused('package', fn () => $this->world->packages->spend($package->id, 'user-1', 'consultation', 'r-1'));
        $this->assertGuestRefused('package', fn () => $this->world->packages->spend($package->id, 'user-2', 'coaching', 'r-1'));
        $this->assertGuestRefused('package', fn () => $this->world->packages->spend('unknown', 'user-1', 'coaching', 'r-1'));
        self::assertSame(2, $this->world->packages->left($package));
    }

    /**
     * SQLite keeps any length: what MySQL and PostgreSQL hold is read in the mapping.
     */
    public function testTheLengthsOfTheColumns(): void
    {
        $this->world->packages->sell('user-1', 1, World::dollars('60.00'));
        $metadata = $this->world->entityManager->getClassMetadata(SessionPackage::class);

        foreach (['id' => [36, true], 'holder' => [255, false], 'currencyCode' => [3, true], 'reference' => [64, false]] as $field => $expected) {
            $mapping = $metadata->getFieldMapping($field);
            self::assertSame($expected, [$mapping->length, $mapping->options['fixed'] ?? false], $field);
        }
    }

    public function testAPackageKeepsToItsBounds(): void
    {
        $value = World::dollars('0.01');
        $now = World::at('2027-03-01 07:00');
        $sold = static fn (string $holder = 'u', int $sessions = 1, ?string $reference = null): SessionPackage => SessionPackage::sold($holder, $sessions, $value, $now, reference: $reference);

        self::assertSame([255, 1_000, 64], [\strlen($sold(str_repeat('u', 255))->holder), $sold(sessions: 1_000)->sessions, \strlen((string) $sold(reference: str_repeat('r', 64))->reference)]);
        self::assertSame('r', $sold(reference: 'r')->reference);
        $this->assertInvalid('The holder of a package is an identifier of 1 to 255 bytes.', static fn (): SessionPackage => $sold(str_repeat('u', 256)));
        $this->assertInvalid('The holder of a package is an identifier of 1 to 255 bytes.', static fn (): SessionPackage => $sold(' '));
        $this->assertInvalid('A package has from 1 to 1000 sessions, not 0.', static fn (): SessionPackage => $sold(sessions: 0));
        $this->assertInvalid('A package has from 1 to 1000 sessions, not 1001.', static fn (): SessionPackage => $sold(sessions: 1_001));
        $this->assertInvalid('A prepaid session is worth more than zero, not 0.00.', static fn (): SessionPackage => SessionPackage::sold('u', 1, World::dollars('0.00'), $now));
        $this->assertInvalid('A package expires after it is sold.', static fn (): SessionPackage => SessionPackage::sold('u', 1, $value, $now, expiresAt: $now));
        $this->assertInvalid('The reference of a package has from 1 to 64 bytes.', static fn (): SessionPackage => $sold(reference: ''));
        $this->assertInvalid('The reference of a package has from 1 to 64 bytes.', static fn (): SessionPackage => $sold(reference: str_repeat('r', 65)));
    }

    public function testAPackageIsFoundByItsReferenceAndTheOldestComesFirst(): void
    {
        $first = $this->world->packages->sell('user-1', 1, World::dollars('60.00'), reference: 'order-1');
        $second = $this->world->packages->sell('user-1', 1, World::dollars('60.00'), reference: 'order-2');
        self::assertSame($second, $this->world->packageRows->byReference('order-2'));
        self::assertSame([$first, $second], $this->world->packageRows->of('user-1'));

        // The order is that of the identifiers, not that of the rows.
        $this->world->entityManager->getConnection()->executeStatement("UPDATE phil_booking_package SET id = 'ffffffff-ffff-7fff-bfff-ffffffffffff' WHERE id = ?", [$first->id]);
        $this->world->entityManager->clear();
        self::assertSame(['order-2', 'order-1'], array_map(static fn (SessionPackage $package): ?string => $package->reference, $this->world->packageRows->of('user-1')));
    }

    private function credit(SessionPackage $package): Instrument
    {
        $credit = $this->world->credits->findStoreCredit('phil-booking-package:'.$package->id, 'CAD');
        self::assertInstanceOf(Instrument::class, $credit);

        return $credit;
    }

    /**
     * @param Closure(): mixed $work
     */
    private function assertInvalid(string $message, Closure $work): void
    {
        try {
            $work();
            self::fail('The definition is refused.');
        } catch (InvalidDefinition $invalidDefinition) {
            self::assertSame($message, $invalidDefinition->getMessage());
        }
    }

    /**
     * @param Closure(): mixed $work
     */
    private function assertGuestRefused(string $reason, Closure $work): void
    {
        try {
            $work();
            self::fail('The request is refused.');
        } catch (GuestRefused $guestRefused) {
            self::assertSame($reason, $guestRefused->reason);
        }
    }
}
