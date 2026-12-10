<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\AbandonedCartBundle\Application\AbandonedCarts;
use Phil\AbandonedCartBundle\Application\ReminderConsents;
use Phil\AbandonedCartBundle\Domain\Consent\ConsentSource;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\SenderIdentity;
use Phil\AbandonedCartBundle\Domain\WatchEnd;
use Phil\AbandonedCartBundle\Infrastructure\Console\PurgeCommand;
use Phil\AbandonedCartBundle\Infrastructure\Console\SweepCommand;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryConsentLedger;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryWatchedCarts;
use Phil\AbandonedCartBundle\Tests\Unit\Fixture\InMemoryOrders;
use Phil\AbandonedCartBundle\Tests\Unit\Fixture\RecordingSender;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(SweepCommand::class)]
#[CoversClass(PurgeCommand::class)]
final class CommandsTest extends TestCase
{
    private RecordingSender $sender;

    private AbandonedCarts $carts;

    private InMemoryOrders $orders;

    private ReminderConsents $consents;

    private LockFactory $locks;

    #[Override]
    protected function setUp(): void
    {
        $this->sender = new RecordingSender();
        $this->orders = new InMemoryOrders();
        $consents = new ReminderConsents(new InMemoryConsentLedger());
        $this->consents = $consents;
        $this->locks = new LockFactory(new InMemoryStore());
        $consents->give(EmailAddress::fromString('ann@example.org'), ConsentSource::Checkout, 'Remind me.', new DateTimeImmutable('2026-12-08T00:00:00Z'));

        $this->carts = new AbandonedCarts(new InMemoryWatchedCarts(), $this->orders, $consents, $this->sender, new SenderIdentity('Shop', 'Address', 'Contact'), $this->locks);

        foreach (['a', 'b', 'c'] as $number) {
            $this->carts->watch($this->orders->cart($number), 'ann@example.org', new DateTimeImmutable('2026-12-08T01:00:00Z'));
        }
    }

    public function testTheSweepRemindsAndCountsAtTheClocksTime(): void
    {
        $this->orders->find('c')?->cancel(new DateTimeImmutable('2026-12-08T02:00:00Z'));
        $tester = $this->tester(new SweepCommand($this->carts, new MockClock('2026-12-08 11:00:00 UTC')), 'phil:abandoned-cart:sweep');

        self::assertSame(Command::SUCCESS, $tester->execute(['--limit' => '1']));
        self::assertSame('1 reminded, 0 failed, 0 no longer watched.', trim($tester->getDisplay()));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame('1 reminded, 0 failed, 1 no longer watched.', trim($tester->getDisplay()));
    }

    public function testTheSweepTakesFiveHundredCartsByDefault(): void
    {
        for ($i = 0; $i < 1_001; ++$i) {
            $this->carts->watch($this->orders->cart('D-'.$i), 'ann@example.org', new DateTimeImmutable('2026-12-08T01:00:00Z'));
        }

        $sweep = $this->tester(new SweepCommand($this->carts, new MockClock('2026-12-08 11:00:00 UTC')), 'phil:abandoned-cart:sweep');
        $sweep->execute([]);

        self::assertSame('500 reminded, 0 failed, 0 no longer watched.', trim($sweep->getDisplay()));
    }

    public function testThePurgeTakesAThousandCartsByDefault(): void
    {
        for ($i = 0; $i < 1_001; ++$i) {
            $this->carts->watch($this->orders->cart('D-'.$i), 'ann@example.org', new DateTimeImmutable('2026-12-08T01:00:00Z'));
            $this->carts->end('D-'.$i, WatchEnd::Emptied, new DateTimeImmutable('2026-12-08T02:00:00Z'));
        }

        $purge = $this->tester(new PurgeCommand($this->carts, new MockClock('2026-12-08 03:00:00 UTC')), 'phil:abandoned-cart:purge');
        $purge->execute([]);

        self::assertSame('1000 carts deleted, 0 consent histories deleted.', trim($purge->getDisplay()));
    }

    public function testTheSweepFailsWhenAReminderDoesNotLeave(): void
    {
        $this->sender->failing = ['b'];
        $tester = $this->tester(new SweepCommand($this->carts, new MockClock('2026-12-08 11:00:00 UTC')), 'phil:abandoned-cart:sweep');

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertSame('2 reminded, 1 failed, 0 no longer watched.', trim($tester->getDisplay()));
    }

    public function testTheSweepWaitsForTheDelay(): void
    {
        $tester = $this->tester(new SweepCommand($this->carts, new MockClock('2026-12-08 10:59:59 UTC')), 'phil:abandoned-cart:sweep');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame('0 reminded, 0 failed, 0 no longer watched.', trim($tester->getDisplay()));
    }

    public function testThePurgeCountsAtTheClocksTimeWithinItsLimit(): void
    {
        foreach (['a', 'b', 'c'] as $number) {
            $this->carts->end($number, WatchEnd::Emptied, new DateTimeImmutable('2026-12-08T02:00:00Z'));
        }

        $tester = $this->tester(new PurgeCommand($this->carts, new MockClock('2026-12-08 03:00:00 UTC')), 'phil:abandoned-cart:purge');

        self::assertSame(Command::SUCCESS, $tester->execute(['--limit' => '2']));
        self::assertSame('2 carts deleted, 0 consent histories deleted.', trim($tester->getDisplay()));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame('1 carts deleted, 0 consent histories deleted.', trim($tester->getDisplay()));
    }

    public function testThePurgeKeepsAReminderWithinTheRetention(): void
    {
        $this->carts->sweep(new DateTimeImmutable('2026-12-08T11:00:00Z'));
        $tester = $this->tester(new PurgeCommand($this->carts, new MockClock('2027-03-08 11:00:00 UTC')), 'phil:abandoned-cart:purge');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame('0 carts deleted, 0 consent histories deleted.', trim($tester->getDisplay()));
    }

    public function testThePurgeDeletesTheConsentHistoriesPastThePrescriptionWithinTheSameLimit(): void
    {
        foreach (['a', 'b', 'c'] as $number) {
            $this->carts->end($number, WatchEnd::Emptied, new DateTimeImmutable('2026-12-08T02:00:00Z'));
        }

        foreach (['bob', 'cy', 'di'] as $name) {
            $this->consents->withdraw(EmailAddress::fromString($name.'@example.org'), ConsentSource::Preferences, 'No.', new DateTimeImmutable('2026-12-08T02:00:00Z'));
        }

        $tester = $this->tester(new PurgeCommand($this->carts, new MockClock('2029-12-08 03:00:00 UTC')), 'phil:abandoned-cart:purge');

        self::assertSame(Command::SUCCESS, $tester->execute(['--limit' => '2']));
        self::assertSame('2 carts deleted, 2 consent histories deleted.', trim($tester->getDisplay()));
    }

    public function testASweepStartedWhileAnotherRunsSaysSoAndSucceeds(): void
    {
        $running = $this->locks->createLock(AbandonedCarts::SWEEP_LOCK);
        $running->acquire();

        $tester = $this->tester(new SweepCommand($this->carts, new MockClock('2026-12-08 11:00:00 UTC')), 'phil:abandoned-cart:sweep');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame('Another sweep is running.', trim($tester->getDisplay()));
        self::assertSame([], $this->sender->sent);
    }

    private function tester(SweepCommand|PurgeCommand $command, string $name): CommandTester
    {
        $application = new Application();
        $application->addCommand($command);

        return new CommandTester($application->find($name));
    }
}
