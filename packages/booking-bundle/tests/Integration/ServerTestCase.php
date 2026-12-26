<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\BookingBundle\Domain\DepositState;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\ReservationBundle\Domain\Status\ReservationStatus;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The bookings on a real server read from the environment: what comes back is what was kept, and requests at the same
 * instant by several processes never use a link, a proposal or a session twice, nor lose a deposit.
 */
abstract class ServerTestCase extends TestCase
{
    private const int RACERS = 5;

    private ?World $world = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        $this->world?->drop();
        $this->world?->entityManager->getConnection()->close();
        $this->world = null;
    }

    public function testAnAppointmentComesBackWhole(): void
    {
        $world = $this->world();
        $booked = $world->bookings->book('coaching', World::at('2027-03-03 10:00'), World::guest('Zoé 🎲', note: "Ligne un\nLigne deux", locale: 'fr_CA'));
        $world->entityManager->clear();
        $read = $world->guests->get($booked->reservation);

        self::assertInstanceOf(GuestAppointment::class, $read);
        self::assertNotSame($booked, $read);
        self::assertSame(['Zoé 🎲', "Ligne un\nLigne deux", 'fr_CA', DepositState::Awaited, 1], [$read->name, $read->note, $read->locale, $read->depositState(), $read->version()]);
        self::assertEquals([World::at('2027-03-03 11:00'), World::dollars('20.00')], [$read->endsAt(), $read->deposit()]);
    }

    public function testTheTablesOfTheLinksTheProposalsAndThePackages(): void
    {
        $world = $this->world();
        $link = $world->invitations->link('private', World::at('2027-03-10 00:00'));
        $proposal = $world->invitations->propose('consultation', [World::at('2027-03-03 11:00')], World::at('2027-03-02 10:00'));
        $package = $world->packages->sell('user-1', 2, World::dollars('60.00'), ['consultation'], reference: 'order-1');
        $world->entityManager->clear();

        $world->bookings->book('private', World::at('2027-03-03 10:00'), World::guest(), link: $link->id);
        self::assertFalse($world->links->take($link->id, $world->clock->now()));
        $world->bookings->accept($proposal->id, World::at('2027-03-03 11:00'), World::guest());
        self::assertFalse($world->proposals->claim($proposal->id, $world->clock->now()));
        $paid = $world->bookings->book('consultation', World::at('2027-03-03 13:00'), World::guest(), holder: 'user-1', package: $package->id);
        $sold = $world->packages->sell('user-1', 2, World::dollars('60.00'), ['consultation'], reference: 'order-1');
        self::assertSame([$package->id, ['consultation'], 1], [$sold->id, $sold->types, $world->packages->left($sold)]);

        $world->bookings->cancel($paid->reservation);
        self::assertSame(2, $world->packages->left($sold));
        self::assertCount(1, $world->guests->about('user-1'));
        self::assertCount(2, $world->guests->about('ADA@example.org'));
        self::assertSame([3, 1, 1], [$world->guests->purge(World::at('2027-03-04 00:00')), $world->links->purge(World::at('2027-04-01 00:00')), $world->proposals->purge(World::at('2027-04-01 00:00'))]);
    }

    public function testATimeIsBookedOnce(): void
    {
        $world = $this->world();

        self::assertSame(['booked', ...array_fill(0, self::RACERS - 1, 'refused')], $this->race(array_fill(0, self::RACERS, ['book', 'consultation', '2027-03-03 10:00'])));
        self::assertSame(1, $world->count(GuestAppointment::TABLE));
    }

    public function testTheLastUseOfALinkIsTakenOnce(): void
    {
        $world = $this->world();
        $link = $world->invitations->link('private', World::at('2027-03-10 00:00'), maxUses: 2);

        self::assertSame(['booked', 'booked', 'link', 'link', 'link'], $this->race(array_map(static fn (int $hour): array => ['link', $link->id, '2027-03-03 '.$hour.':00'], range(10, 14))));
        $world->entityManager->clear();
        self::assertSame(2, $world->links->get($link->id)?->uses());
        self::assertSame(2, $this->live($world));
    }

    public function testAProposalIsAnsweredOnce(): void
    {
        $world = $this->world();
        $starts = array_map(static fn (int $hour): DateTimeImmutable => World::at('2027-03-03 '.$hour.':00'), range(10, 14));
        $proposal = $world->invitations->propose('consultation', $starts, World::at('2027-03-02 10:00'));

        self::assertSame(['booked', ...array_fill(0, self::RACERS - 1, 'proposal')], $this->race(array_map(static fn (int $hour): array => ['accept', $proposal->id, '2027-03-03 '.$hour.':00'], range(10, 14))));
        self::assertSame(1, $this->live($world));
    }

    public function testTheLastSessionPaysOnce(): void
    {
        $world = $this->world();
        $package = $world->packages->sell('user-1', 2, World::dollars('60.00'));

        self::assertSame(['booked', 'booked', 'package_spent', 'package_spent', 'package_spent'], $this->race(array_map(static fn (int $hour): array => ['package', $package->id, '2027-03-03 '.$hour.':00'], range(10, 14))));
        $world->entityManager->clear();
        self::assertSame(0, $world->packages->left($world->packageRows->get($package->id) ?? self::fail('The package is gone.')));
        self::assertSame(2, $this->live($world));
    }

    public function testAPackageIsSoldOncePerReference(): void
    {
        $world = $this->world();
        $outcomes = $this->race(array_fill(0, self::RACERS, ['sell', 'order-1', '']));

        // The calls that lost find the package when they are made again.
        self::assertContains('sold', $outcomes);
        self::assertSame([], array_diff($outcomes, ['sold', 'conflict']));
        self::assertSame('order-1', $world->packages->sell('user-1', 2, World::dollars('60.00'), reference: 'order-1')->reference);
        self::assertSame([1, 1], [$world->count(SessionPackage::TABLE), $world->count('phil_commerce_stored_value_instrument')]);
    }

    public function testADepositConfirmedSeveralTimesBooksOnce(): void
    {
        $world = $this->world();
        $held = $world->bookings->book('coaching', World::at('2027-03-03 10:00'), World::guest());
        $outcomes = $this->race(array_fill(0, self::RACERS, ['paid', $held->reservation, '']));

        self::assertSame([], array_diff($outcomes, ['paid', 'conflict']));
        self::assertContains('paid', $outcomes);
        $world->entityManager->clear();
        self::assertTrue($world->bookings->depositPaid($held->reservation));
        self::assertSame(DepositState::Paid, $world->guests->get($held->reservation)?->depositState());
    }

    public function testADepositPaidWhileTheAppointmentIsCancelledIsNeverLost(): void
    {
        $world = $this->world();

        foreach (range(10, 13) as $hour) {
            $held = $world->bookings->book('coaching', World::at('2027-03-03 '.$hour.':00'), World::guest());
            $outcomes = $this->race([['paid', $held->reservation, ''], ['cancel', $held->reservation, '']]);
            self::assertSame([], array_diff($outcomes, ['paid', 'not_paid', 'cancelled', 'conflict', 'not_live']));

            // The payment provider calls again.
            $world->entityManager->clear();
            $booked = $world->bookings->depositPaid($held->reservation);
            $world->entityManager->clear();
            self::assertSame(
                $booked ? [ReservationStatus::Confirmed, DepositState::Paid] : [ReservationStatus::Cancelled, DepositState::Refunded],
                [$world->reservation($held->reservation)->status(), $world->guests->get($held->reservation)?->depositState()],
            );
        }
    }

    public function testAnAppointmentIsCancelledOnce(): void
    {
        $world = $this->world();
        $package = $world->packages->sell('user-1', 1, World::dollars('60.00'));
        $booked = $world->bookings->book('consultation', World::at('2027-03-03 10:00'), World::guest(), holder: 'user-1', package: $package->id);
        $outcomes = $this->race(array_fill(0, self::RACERS, ['cancel', $booked->reservation, '']));

        self::assertSame(['cancelled'], array_values(array_diff($outcomes, ['conflict', 'not_live'])));
        $world->entityManager->clear();
        self::assertSame(1, $world->packages->left($world->packageRows->get($package->id) ?? self::fail('The package is gone.')));
    }

    private function world(): World
    {
        return $this->world = new World($this->connect());
    }

    private function connect(): Connection
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server (phil-dev services up).', $this->variable()));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    private function live(World $world): int
    {
        $count = $world->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM phil_reservation WHERE status = ?', [ReservationStatus::Confirmed->value]);

        return is_numeric($count) ? (int) $count : self::fail('A count is a number.');
    }

    /**
     * One process for each, set off together.
     *
     * @param list<array{string, string, string}> $racers what each does, on what, and when
     *
     * @return list<string> what each got, sorted
     */
    private function race(array $racers): array
    {
        $php = new PhpExecutableFinder()->find(false);
        self::assertIsString($php);
        $barrier = sys_get_temp_dir().'/phil-booking-race-'.bin2hex(random_bytes(8));
        $processes = [];

        foreach ($racers as [$action, $target, $start]) {
            $process = new Process([$php, __DIR__.'/race.php', (string) getenv($this->variable()), $action, $target, $start, $barrier]);
            $process->start();
            $processes[] = $process;
        }

        // Every racer has had the time to connect; the file sets them off together.
        usleep(800_000);
        touch($barrier);
        $outcomes = [];

        foreach ($processes as $process) {
            $process->wait();
            self::assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $outcomes[] = trim($process->getOutput());
        }

        unlink($barrier);
        sort($outcomes);

        return $outcomes;
    }
}
