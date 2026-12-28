<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Infrastructure;

use DateTimeZone;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\FieldMapping;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\MembershipBundle\Application\Memberships;
use Phil\MembershipBundle\Application\RenewalReminders;
use Phil\MembershipBundle\Domain\Event\MembershipExpiring;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Domain\Model\AttachedMember;
use Phil\MembershipBundle\Domain\Model\Membership;
use Phil\MembershipBundle\Domain\Model\MembershipUse;
use Phil\MembershipBundle\Infrastructure\Console\RemindRenewalsCommand;
use Phil\MembershipBundle\Infrastructure\Doctrine\DoctrineMembershipRepository;
use Phil\MembershipBundle\Tests\Unit\Support\Levels;
use Phil\MembershipBundle\Tests\Unit\Support\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The Doctrine adapter on an in-memory SQLite database, each read from a fresh unit of work, and the mapping of the
 * models it stores.
 */
#[CoversClass(DoctrineMembershipRepository::class)]
#[CoversClass(Membership::class)]
#[CoversClass(MembershipUse::class)]
#[CoversClass(RemindRenewalsCommand::class)]
final class DoctrineMembershipRepositoryTest extends TestCase
{
    private EntityManager $entityManager;

    private DoctrineMembershipRepository $memberships;

    protected function setUp(): void
    {
        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver([\dirname(__DIR__, 3).'/src/Domain/Model']));
        $config->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        new SchemaTool($this->entityManager)->createSchema($this->entityManager->getMetadataFactory()->getAllMetadata());
        $this->memberships = new DoctrineMembershipRepository($this->entityManager);
    }

    public function testAMembershipIsStoredAndFound(): void
    {
        $this->memberships->add($this->membership('m-1', 'ada', Source::subscription('sub-1'), '2026-01-01', '2027-01-01'));
        $this->flush();

        $found = $this->memberships->find('m-1');

        self::assertSame(['ada', 'individual', 'sub-1'], [$found?->member, $found?->level(), $found?->sourceReference]);
        self::assertEquals(Levels::at('2027-01-31'), $found?->graceEndsAt());
        self::assertNull($this->memberships->find('gone'));
        self::assertSame('m-1', $this->memberships->findByCard(substr(hash('sha256', 'm-1'), 0, 32))?->id);
        self::assertNull($this->memberships->findByCard(str_repeat('f', 32)));
    }

    public function testMembershipsAreFoundBySource(): void
    {
        $this->memberships->add($this->membership('m-2', 'ada', Source::subscription('sub-1'), '2026-01-01', '2027-01-01'));
        $this->memberships->add($this->membership('m-1', 'ada', Source::subscription('sub-1'), '2026-01-01', '2027-01-01'));
        $this->memberships->add($this->membership('m-0', 'ada', Source::subscription('sub-1'), '2026-02-01', '2027-01-01'));
        $this->memberships->add($this->membership('m-3', 'ada', Source::purchase('sub-1'), '2026-01-01', '2027-01-01'));
        $this->memberships->add($this->membership('m-4', 'ada', Source::manual(), '2026-01-01', '2027-01-01'));
        $this->memberships->add($this->membership('m-5', 'ada', Source::manual('board'), '2026-01-01', '2027-01-01'));
        $this->flush();

        self::assertSame(['m-1', 'm-2', 'm-0'], $this->ids($this->memberships->fromSource(Source::subscription('sub-1'))));
        self::assertSame(['m-4'], $this->ids($this->memberships->fromSource(Source::manual())));
        self::assertSame(['m-5'], $this->ids($this->memberships->fromSource(Source::manual('board'))));
    }

    public function testAMembersMembershipsOldestFirst(): void
    {
        $this->memberships->add($this->membership('m-2', 'ada', Source::manual(), '2026-01-01', '2027-01-01'));
        $this->memberships->add($this->membership('m-1', 'ada', Source::manual('b'), '2026-01-01', '2027-01-01'));
        $this->memberships->add($this->membership('m-0', 'ada', Source::manual('c'), '2026-02-01', '2027-01-01'));
        $this->memberships->add($this->membership('m-3', 'bob', Source::manual(), '2025-01-01', '2027-01-01'));
        $this->flush();

        self::assertSame(['m-1', 'm-2', 'm-0'], $this->ids($this->memberships->heldBy('ada')));
    }

    public function testAttachedMembersAndTheMembershipsAttachingThem(): void
    {
        $this->memberships->add($this->membership('m-2', 'ada', Source::manual(), '2026-01-01', '2027-01-01'));
        $this->memberships->add($this->membership('m-1', 'cy', Source::manual(), '2026-01-01', '2027-01-01'));
        $this->memberships->attach(new AttachedMember('m-2', 'eve', Levels::at('2026-01-03')));
        $this->memberships->attach(new AttachedMember('m-2', 'bob', Levels::at('2026-01-03')));
        $this->memberships->attach(new AttachedMember('m-2', 'dee', Levels::at('2026-01-02')));
        $this->memberships->attach(new AttachedMember('m-1', 'bob', Levels::at('2026-01-02')));
        $this->flush();

        self::assertSame(['dee', 'bob', 'eve'], array_map(static fn (AttachedMember $attached): string => $attached->member, $this->memberships->attachedTo('m-2')));
        self::assertSame(['m-1', 'm-2'], $this->ids($this->memberships->attaching('bob')));

        $this->memberships->detach($this->memberships->attachedTo('m-2')[0]);
        $this->flush();

        self::assertCount(2, $this->memberships->attachedTo('m-2'));
    }

    public function testTheRosterReadsGoodStandingInSql(): void
    {
        $this->memberships->add($this->membership('a', 'ada', Source::manual(), '2026-01-01', '2026-06-01'));
        $this->memberships->add($this->membership('b', 'bob', Source::manual('x'), '2026-03-01', null));
        $this->memberships->add($this->membership('c', 'ada', Source::manual('y'), '2026-01-01', '2027-01-01'));

        $cancelled = $this->membership('d', 'dee', Source::manual(), '2026-01-01', '2027-01-01');
        $cancelled->cancel(Levels::at('2026-04-01'));

        $this->memberships->add($cancelled);
        $this->memberships->attach(new AttachedMember('a', 'cy', Levels::at('2026-01-02')));
        $this->memberships->attach(new AttachedMember('c', 'cy', Levels::at('2026-01-02')));
        $this->memberships->attach(new AttachedMember('d', 'eve', Levels::at('2026-01-02')));
        $this->memberships->attach(new AttachedMember('c', 'bob', Levels::at('2026-01-02')));
        $this->flush();

        self::assertSame(['ada', 'bob', 'cy', 'dee', 'eve'], $this->memberships->inGoodStandingAt(Levels::at('2026-02-01'), 10));
        self::assertSame(['ada', 'bob', 'cy'], $this->memberships->inGoodStandingAt(Levels::at('2026-04-01'), 10));
        self::assertSame(['bob'], $this->memberships->inGoodStandingAt(Levels::at('2026-04-01'), 1, 1));
        self::assertSame(3, $this->memberships->countInGoodStandingAt(Levels::at('2026-04-01')));
        self::assertSame(['bob'], $this->memberships->inGoodStandingAt(Levels::at('2027-02-01'), 10), 'past their grace, ada and cy are out');
        self::assertSame(['ada', 'bob', 'cy'], $this->memberships->inGoodStandingAt(Levels::at('2027-01-30'), 10), 'in their grace, they are in');
        self::assertSame(0, $this->memberships->countInGoodStandingAt(Levels::at('2025-12-31')));
    }

    public function testTheMembershipsAwaitingAReminder(): void
    {
        $this->memberships->add($this->membership('a', 'ada', Source::manual(), '2025-07-01', '2026-07-01'));
        $this->memberships->add($this->membership('b', 'bob', Source::manual('x'), '2025-07-15', '2026-07-15'));
        $this->memberships->add($this->membership('b0', 'bob', Source::manual('y'), '2025-07-15', '2026-07-15'));
        $this->memberships->add($this->membership('c', 'cy', Source::manual(), '2025-07-31', '2026-07-31'));
        $this->memberships->add($this->membership('s', 'sam', Source::subscription('sub'), '2025-07-10', '2026-07-10'));
        $this->memberships->add($this->membership('l', 'lia', Source::manual(), '2025-07-10', null));

        $cancelled = $this->membership('d', 'dee', Source::manual(), '2025-07-10', '2026-07-10');
        $cancelled->cancel(Levels::at('2026-01-01'));

        $this->memberships->add($cancelled);
        $reminded = $this->membership('r', 'rae', Source::manual(), '2025-07-10', '2026-07-10');
        $reminded->markReminded();

        $this->memberships->add($reminded);
        $this->flush();

        self::assertSame(['a', 'b', 'b0'], $this->ids($this->memberships->awaitingReminder(Levels::at('2026-07-01'), Levels::at('2026-07-31'), 10)));
        self::assertSame(['a', 'b'], $this->ids($this->memberships->awaitingReminder(Levels::at('2026-07-01'), Levels::at('2026-07-31'), 2)));
        self::assertSame(['b', 'b0'], $this->ids($this->memberships->awaitingReminder(Levels::at('2026-07-01 00:01'), Levels::at('2026-07-31'), 10)));

        $renewed = $this->memberships->find('r');
        self::assertNotNull($renewed);
        $renewed->renew(Levels::individual(), Levels::at('2026-07-01'));
        $this->flush();

        self::assertSame(['r'], $this->ids($this->memberships->awaitingReminder(Levels::at('2027-07-01'), Levels::at('2027-07-31'), 10)));
    }

    public function testUsesAreStoredAndRemoved(): void
    {
        $this->memberships->add($this->membership('m-1', 'ada', Source::manual(), '2026-01-01', '2027-01-01'));
        $this->memberships->addUse(new MembershipUse('m-1', 'b', 'ada', Levels::at('2026-02-01')));
        $this->memberships->addUse(new MembershipUse('m-1', 'a', 'ada', Levels::at('2026-02-01'), Levels::at('2026-03-01'), Levels::at('2026-03-02')));
        $this->memberships->addUse(new MembershipUse('m-1', 'c', 'bob', Levels::at('2026-01-15')));
        $this->flush();

        $uses = $this->memberships->usesOf('m-1');

        self::assertSame(['c', 'a', 'b'], array_map(static fn (MembershipUse $use): string => $use->usage, $uses));
        self::assertEquals(Levels::at('2026-03-02'), $uses[1]->validUntil);

        $this->memberships->removeUse($uses[0]);
        $this->flush();

        self::assertCount(2, $this->memberships->usesOf('m-1'));
        self::assertSame([], $this->memberships->usesOf('m-2'));
    }

    public function testTheColumns(): void
    {
        self::assertSame([
            'level' => ['level', 64, false],
            'renewals' => ['renewals', null, false],
            'graceEndsAt' => ['grace_ends_at', null, true],
            'cancelledAt' => ['cancelled_at', null, true],
            'uses' => ['uses', null, false],
            'remindedFor' => ['reminded_for', null, true],
            'id' => ['id', 36, false],
            'member' => ['member', 255, false],
            'sourceKind' => ['source_kind', 16, false],
            'sourceReference' => ['source_reference', 255, true],
            'memberSince' => ['member_since', null, false],
            'cardCode' => ['card_code', 32, false],
            'continuousSince' => ['continuous_since', null, false],
            'endsAt' => ['ends_at', null, true],
        ], $this->columns(Membership::class));
        self::assertSame([
            'membershipId' => ['membership_id', 36, false],
            'usage' => ['usage_ref', 255, false],
            'beneficiary' => ['beneficiary', 255, false],
            'usedAt' => ['used_at', null, false],
            'validFrom' => ['valid_from', null, true],
            'validUntil' => ['valid_until', null, true],
        ], $this->columns(MembershipUse::class));
    }

    /**
     * The command run every day tells each member once per end, in batches: nothing else flushes around it.
     */
    public function testTheCommandKeepsWhoWasReminded(): void
    {
        foreach (['ada', 'bob', 'cy'] as $member) {
            $this->memberships->add($this->membership('m-'.$member, $member, Source::manual(), '2025-07-01', '2026-07-01'));
        }

        $this->flush();
        $dispatcher = new RecordingDispatcher();
        $command = new RemindRenewalsCommand(new RenewalReminders($this->memberships, $dispatcher, 30, 2), new MockClock(Levels::at('2026-06-10')), $this->entityManager);
        $output = new BufferedOutput();

        for ($run = 0; $run < 3; ++$run) {
            self::assertSame(Command::SUCCESS, $command(new SymfonyStyle(new ArrayInput([]), $output)));
            $this->entityManager->clear();
        }

        self::assertSame(['ada', 'bob', 'cy'], array_map(static fn (object $event): ?string => $event instanceof MembershipExpiring ? $event->member : null, $dispatcher->events));
        preg_match_all('/\d renewal reminders?(?= dispatched\.)/', $output->fetch(), $said);
        self::assertSame(['2 renewal reminders', '1 renewal reminder', '0 renewal reminders'], $said[0]);
    }

    /**
     * A listener that fails on one member leaves those told before it told; when it closed the entity manager, its own
     * failure is the one said.
     */
    #[TestWith([false, 1])]
    #[TestWith([true, 0])]
    public function testAListenerThatFailsDoesNotForgetTheMembersAlreadyTold(bool $closes, int $kept): void
    {
        $this->memberships->add($this->membership('m-ada', 'ada', Source::manual(), '2025-07-01', '2026-07-01'));
        $this->memberships->add($this->membership('m-bob', 'bob', Source::manual(), '2025-07-02', '2026-07-02'));
        $this->flush();
        $dispatcher = new readonly class($closes ? $this->entityManager : null) implements EventDispatcherInterface {
            public function __construct(
                private ?EntityManagerInterface $closed,
            ) {
            }

            #[Override]
            public function dispatch(object $event): object
            {
                if ($event instanceof MembershipExpiring && 'bob' === $event->member) {
                    $this->closed?->close();

                    throw new RuntimeException('The mailer is down.');
                }

                return $event;
            }
        };

        try {
            new RemindRenewalsCommand(new RenewalReminders($this->memberships, $dispatcher, 30, 10), new MockClock(Levels::at('2026-06-10')), $this->entityManager)(new SymfonyStyle(new ArrayInput([]), new BufferedOutput()));
            self::fail('The failure of the listener was hidden.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The mailer is down.', $runtimeException->getMessage());
        }

        self::assertCount($kept, $this->entityManager->getConnection()->fetchFirstColumn('SELECT id FROM phil_membership WHERE reminded_for IS NOT NULL'));
    }

    public function testAUseReleasedTwiceBeforeTheFlushIsGivenBackOnce(): void
    {
        $service = new Memberships($this->memberships, Levels::catalog(), new DateTimeZone('America/Toronto'));
        $id = $service->grant('ada', 'family', Source::manual(), Levels::at('2026-01-01'))->id;
        $this->flush();

        foreach (['ticket-1', 'ticket-2', 'ticket-3'] as $usage) {
            $service->recordUse($id, $usage, 'ada', Levels::at('2026-02-01'));
        }

        $this->flush();
        $service->releaseUse($id, 'ticket-1');
        $service->releaseUse($id, 'ticket-1');
        self::assertSame(2, $this->memberships->find($id)?->uses());
        $this->flush();

        $service->releaseUse($id, 'ticket-1');
        self::assertSame(2, $this->memberships->find($id)?->uses());
        self::assertCount(2, $this->memberships->usesOf($id));
    }

    private function membership(string $id, string $member, Source $source, string $start, ?string $end): Membership
    {
        return Membership::grant($id, $member, Levels::individual(), $source, Levels::at($start), null === $end ? null : Levels::at($end), substr(hash('sha256', $id), 0, 32));
    }

    /**
     * @param class-string $class
     *
     * @return array<string, array{string, int|null, bool}>
     */
    private function columns(string $class): array
    {
        return array_map(
            static fn (FieldMapping $field): array => [$field->columnName, $field->length, true === $field->nullable],
            $this->entityManager->getClassMetadata($class)->fieldMappings,
        );
    }

    private function flush(): void
    {
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    /**
     * @param list<Membership> $memberships
     *
     * @return list<string>
     */
    private function ids(array $memberships): array
    {
        return array_map(static fn (Membership $membership): string => $membership->id, $memberships);
    }
}
