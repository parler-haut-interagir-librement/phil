<?php

declare(strict_types=1);

namespace Phil\WaitlistBundle\Tests\Unit\Integration\Privacy;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use Phil\WaitlistBundle\Application\Policy\FirstInLine;
use Phil\WaitlistBundle\Application\Waitlists;
use Phil\WaitlistBundle\Domain\Event\EntryLeft;
use Phil\WaitlistBundle\Domain\Event\PlaceOffered;
use Phil\WaitlistBundle\Domain\Model\Entry;
use Phil\WaitlistBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\WaitlistBundle\Infrastructure\Doctrine\DoctrineEntryRepository;
use Phil\WaitlistBundle\Infrastructure\Doctrine\DoctrineWaitlistRepository;
use Phil\WaitlistBundle\Integration\Privacy\WaitlistPrivacy;
use Phil\WaitlistBundle\Tests\Unit\Fixture\RecordingEvents;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The access and erasure requests of `ann` on a database read in its raw rows, beside `Ann`, whose identifier differs by
 * its case only.
 */
abstract class WaitlistPrivacyTestCase extends TestCase
{
    use AssertsRawErasure;

    private EntityManager $entityManager;

    private MockClock $clock;

    private RecordingEvents $events;

    private Waitlists $waitlists;

    private WaitlistPrivacy $privacy;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 4).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager($this->connect(), $configuration);
        $this->entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());
        $tool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $entries = new DoctrineEntryRepository($this->entityManager);
        $this->clock = new MockClock('2026-12-01 12:00:00 UTC');
        $this->events = new RecordingEvents();
        $this->waitlists = new Waitlists(new DoctrineWaitlistRepository($this->entityManager), $entries, new FirstInLine(), $this->clock, $this->events);
        $this->privacy = new WaitlistPrivacy($entries, $this->waitlists);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    public function testTheExportGivesTheEntriesOfTheParticipantOnly(): void
    {
        $this->entries();
        $entry = ['subject_type' => 'session', 'places' => 1, 'offered_at' => null, 'offer_expires_at' => null, 'ended_at' => null];

        self::assertEquals(['entries' => [
            [...$entry, 'subject_id' => 's-1', 'places' => 2, 'status' => 'offered', 'joined_at' => '2026-12-01T12:00:00+00:00', 'offered_at' => '2026-12-01T12:00:03+00:00', 'offer_expires_at' => '2026-12-01T13:00:03+00:00'],
            [...$entry, 'subject_id' => 's-2', 'status' => 'left', 'joined_at' => '2026-12-01T12:00:01+00:00', 'ended_at' => '2026-12-01T12:00:03+00:00'],
            [...$entry, 'subject_id' => 's-3', 'status' => 'waiting', 'joined_at' => '2026-12-01T12:00:02+00:00'],
        ]], $this->privacy->export(DataSubject::fromString('ann')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ánn')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('bob')));
    }

    public function testTheErasureOffersThePlacesToTheNextAndDeletesTheEntries(): void
    {
        [$offered, $waiting, $next] = $this->entries();
        $before = \count($this->events->events);
        $this->entityManager->clear();

        $report = self::assertErasureLeavesNoPersonalValue($this->entityManager->getConnection(), $this->privacy, DataSubject::fromString('ann'), PersonalColumns::named(Entry::TABLE, Entry::TABLE, ['participant'], ['participant' => 'ann']));

        self::assertSame([Entry::TABLE => ErasureEffect::Deleted], $report->effects);
        self::assertEquals([
            new EntryLeft($offered->id, $offered->waitlist()->id),
            new PlaceOffered($next->id, $next->waitlist()->id),
            new EntryLeft($waiting->id, $waiting->waitlist()->id),
        ], \array_slice($this->events->events, $before));
        self::assertSame([['id' => $next->id, 'participant' => 'Ann', 'status' => 'offered']], $this->entityManager->getConnection()->fetchAllAssociative('SELECT id, participant, status FROM '.Entry::TABLE));

        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ann')));
        self::assertCount($before + 3, $this->events->events);
    }

    /**
     * `ann` holds an offer on a list, left another and waits on a third; `Ann` is next on the first.
     *
     * @return array{Entry, Entry, Entry} the offer and the wait of `ann`, then the wait of `Ann`
     */
    private function entries(): array
    {
        [$first, $second, $third] = array_map(fn (string $id): string => $this->waitlists->open('session', $id, offerWindow: 3600)->id, ['s-1', 's-2', 's-3']);
        $offered = $this->waitlists->join($first, 'ann', 2);
        $this->clock->sleep(1);
        $left = $this->waitlists->join($second, 'ann');
        $this->clock->sleep(1);
        $waiting = $this->waitlists->join($third, 'ann');
        $next = $this->waitlists->join($first, 'Ann', 2);
        $this->clock->sleep(1);
        $this->waitlists->leave($left->id);
        $this->waitlists->release($first, 2);

        return [$offered, $waiting, $next];
    }

    /**
     * The variable of the server's URL, or null for SQLite in memory.
     */
    abstract protected function variable(): ?string;

    private function connect(): Connection
    {
        $variable = $this->variable();

        if (null === $variable) {
            return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        }

        $url = getenv($variable);

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $variable));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }
}
