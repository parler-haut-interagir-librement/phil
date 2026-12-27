<?php

declare(strict_types=1);

namespace Phil\CalendarBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\DefaultTypedFieldMapper;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CalendarBundle\Domain\Choice\ChoiceSource;
use Phil\CalendarBundle\Domain\Model\Attendance;
use Phil\CalendarBundle\Domain\Model\CalendarChoice;
use Phil\CalendarBundle\Domain\Model\Event;
use Phil\CalendarBundle\Domain\Model\EventHost;
use Phil\CalendarBundle\Domain\Model\PersonalFeedToken;
use Phil\CalendarBundle\Domain\Model\Venue;
use Phil\CalendarBundle\Domain\ValueObject\Member;
use Phil\CalendarBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineAttendanceRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineCalendarChoiceRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineEventRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrinePersonalFeedTokenRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineVenueRepository;
use Phil\Recurrence\RecurrenceRule;
use Phil\RecurrenceBundle\Infrastructure\Doctrine\RecurrenceRuleColumnType;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the attendances, the choices, the proposals, the hosts and the feeds of `Ann` and of `ann` stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $before = $this->entityManager();
        $this->createTables($before);
        $this->populate($before);

        $connection = $before->getConnection();
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_calendar_attendance', 'phil_calendar_choice', 'phil_calendar_event', 'phil_calendar_event_host', 'phil_calendar_feed_token', 'phil_calendar_venue']);
        $rows = $read();
        self::assertNotContains([], $rows);

        $entityManager = $this->entityManager(new BinaryKeysListener());
        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $read());

        $attendances = new DoctrineAttendanceRepository($entityManager);
        $choices = new DoctrineCalendarChoiceRepository($entityManager);
        $events = new DoctrineEventRepository($entityManager);
        $tokens = new DoctrinePersonalFeedTokenRepository($entityManager);
        $venues = new DoctrineVenueRepository($entityManager);
        $at = $this->at('2026-12-01');
        $theirs = Member::of('member', 'Ann');
        $member = Member::of('member', 'ann');
        $event = $events->proposalsOf($theirs, 10)[0] ?? null;
        self::assertInstanceOf(Event::class, $event);

        self::assertNull($attendances->of($event, Attendance::EVERY_OCCURRENCE, $member));
        self::assertSame([[], [], [], 0], [$attendances->attendedBy($member), $choices->choicesOf($member, 10), $events->proposalsOf($member, 10), $choices->count($member)]);
        self::assertNull($choices->of($theirs, ChoiceSource::Tag, 'jeux'));
        self::assertNull($tokens->ofMember($member));
        self::assertNull($venues->ofListing('place', 'hall'));
        self::assertInstanceOf(Venue::class, $venues->ofListing('place', 'Hall'));
        self::assertSame([], $events->overlapping($at, $at, 'member', 'ann'));

        $events->saveHost(new EventHost($event, 'member', 'ann'));
        $attendances->save(new Attendance($event, null, $member, $at));
        $choices->save(new CalendarChoice($member, ChoiceSource::Tag, 'Jeux', true, $at));
        $choices->save(new CalendarChoice($theirs, ChoiceSource::Tag, 'jeux', true, $at));

        $tokens->replace(new PersonalFeedToken($member, hash('sha256', 'ann'), $at));

        $attendances->forgetMember($member);
        $choices->forgetMember($member);
        $tokens->forgetMember($member);
        self::assertSame(0, $events->forgetProposer($member));
        $entityManager->clear();

        self::assertSame([$event->id => [Attendance::EVERY_OCCURRENCE]], $attendances->attendedBy($theirs));
        self::assertSame(['Jeux', 'jeux'], [$choices->of($theirs, ChoiceSource::Tag, 'Jeux')?->value(), $choices->of($theirs, ChoiceSource::Tag, 'jeux')?->value()]);
        self::assertSame(hash('sha256', 'Ann'), $tokens->ofMember($theirs)?->digest);
        self::assertCount(1, $events->proposalsOf($theirs, 10));
    }

    public function testATagThatDiffersByAFinalSpaceIsAnotherChoice(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $choices = new DoctrineCalendarChoiceRepository($entityManager);
        $member = Member::of('member', 'Ann');
        $choices->save(new CalendarChoice($member, ChoiceSource::Tag, 'Jeux', false, $this->at('2026-12-01')));

        self::assertNull($choices->of($member, ChoiceSource::Tag, 'Jeux '));
        self::assertSame('Jeux', $choices->of($member, ChoiceSource::Tag, 'Jeux')?->value());
    }

    /**
     * The rows of `Ann` and of `bob`, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $venue = new Venue('Hall');
        $venue->listAs('place', 'Hall');

        $entityManager->persist($venue);

        foreach (['Ann', 'bob'] as $reference) {
            $member = Member::of('member', $reference);
            $event = Event::schedule('Club of '.$reference, $at, $this->at('2026-12-02'), timezone: 'UTC');
            $event->proposeBy($member);

            $entityManager->persist($event);
            $entityManager->persist(new EventHost($event, 'member', $reference));
            $entityManager->persist(new Attendance($event, null, $member, $at));
            $entityManager->persist(new CalendarChoice($member, ChoiceSource::Tag, 'Jeux', false, $at));
            $entityManager->persist(new PersonalFeedToken($member, hash('sha256', $reference), $at));
        }

        $entityManager->flush();
        $entityManager->clear();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * Without the listener, the mapping is that of the version before, whose keys kept the default collation.
     */
    protected function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $types = new DbalConfiguration()->getTypeProvider();
        self::assertInstanceOf(TypeRegistry::class, $types);

        if (!$types->has(RecurrenceRuleColumnType::NAME)) {
            $types->register(RecurrenceRuleColumnType::NAME, RecurrenceRuleColumnType::class);
        }

        $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);
        $config->setTypedFieldMapper(new DefaultTypedFieldMapper([RecurrenceRule::class => RecurrenceRuleColumnType::NAME]));

        $entityManager = new EntityManager($this->connection, $config);

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
        }

        return $entityManager;
    }

    protected function createTables(EntityManager $entityManager): void
    {
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    protected function at(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day.' 10:00:00 UTC');
    }
}
