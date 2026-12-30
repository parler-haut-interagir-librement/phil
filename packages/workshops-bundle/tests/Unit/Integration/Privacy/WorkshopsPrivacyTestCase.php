<?php

declare(strict_types=1);

namespace Phil\WorkshopsBundle\Tests\Unit\Integration\Privacy;

use DateTimeImmutable;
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
use Phil\WorkshopsBundle\Application\Workshops;
use Phil\WorkshopsBundle\Domain\Event\RegistrationCancelled;
use Phil\WorkshopsBundle\Domain\Model\Registration;
use Phil\WorkshopsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\WorkshopsBundle\Infrastructure\Doctrine\DoctrineRegistrationRepository;
use Phil\WorkshopsBundle\Infrastructure\Doctrine\DoctrineSessionRepository;
use Phil\WorkshopsBundle\Infrastructure\Doctrine\DoctrineWorkshopRepository;
use Phil\WorkshopsBundle\Integration\Privacy\WorkshopsPrivacy;
use Phil\WorkshopsBundle\Tests\Unit\Fixture\RecordingEvents;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The access and erasure requests of `ann` on a database read in its raw rows, beside `Ann`, whose identifier differs by
 * its case only.
 */
abstract class WorkshopsPrivacyTestCase extends TestCase
{
    use AssertsRawErasure;

    private EntityManager $entityManager;

    private MockClock $clock;

    private RecordingEvents $events;

    private Workshops $workshops;

    private WorkshopsPrivacy $privacy;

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

        $registrations = new DoctrineRegistrationRepository($this->entityManager);
        $this->clock = new MockClock('2026-12-01 12:00:00 UTC');
        $this->events = new RecordingEvents();
        $this->workshops = new Workshops(new DoctrineWorkshopRepository($this->entityManager), new DoctrineSessionRepository($this->entityManager), $registrations, $this->clock, $this->events);
        $this->privacy = new WorkshopsPrivacy($registrations, $this->workshops, $this->clock);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    public function testTheExportGivesTheRegistrationsOfTheParticipantOnly(): void
    {
        $this->registrations();

        self::assertSame(['registrations' => [
            [
                'workshop' => 'Dice making',
                'starts_at' => '2026-12-05T13:00:00-05:00',
                'ends_at' => '2026-12-05T16:00:00-05:00',
                'seats' => 2,
                'status' => 'confirmed',
                'registered_at' => '2026-12-01T07:00:00-05:00',
                'cancelled_at' => null,
            ],
            [
                'workshop' => 'Dice making',
                'starts_at' => '2026-12-20T13:00:00-05:00',
                'ends_at' => '2026-12-20T16:00:00-05:00',
                'seats' => 1,
                'status' => 'cancelled',
                'registered_at' => '2026-12-01T07:00:01-05:00',
                'cancelled_at' => '2026-12-01T07:00:02-05:00',
            ],
            [
                'workshop' => 'Dice making',
                'starts_at' => '2026-12-20T13:00:00-05:00',
                'ends_at' => '2026-12-20T16:00:00-05:00',
                'seats' => 3,
                'status' => 'confirmed',
                'registered_at' => '2026-12-01T07:00:03-05:00',
                'cancelled_at' => null,
            ],
        ]], $this->privacy->export(DataSubject::fromString('ann')));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ánn')));
    }

    public function testTheErasureFreesTheSeatsToComeAndNamesNobodyAnyMore(): void
    {
        [$past, $cancelled, $coming] = $this->registrations();
        $before = \count($this->events->events);
        $this->entityManager->clear();

        $report = self::assertErasureLeavesNoPersonalValue($this->entityManager->getConnection(), $this->privacy, DataSubject::fromString('ann'), PersonalColumns::named(Registration::TABLE, Registration::TABLE, ['participant'], ['participant' => 'ann']));

        self::assertSame([Registration::TABLE => ErasureEffect::Pseudonymised], $report->effects);
        self::assertEquals([new RegistrationCancelled($coming->id, $coming->session()->id)], \array_slice($this->events->events, $before));
        $rows = $this->entityManager->getConnection()->fetchAllAssociativeIndexed('SELECT id, participant, status, seats FROM '.Registration::TABLE);
        self::assertSame(['confirmed', 'cancelled', 'cancelled'], [$rows[$past->id]['status'], $rows[$cancelled->id]['status'], $rows[$coming->id]['status']]);
        self::assertIsString($rows[$past->id]['participant']);
        self::assertMatchesRegularExpression('/^erased-[0-9a-f-]{36}$/D', $rows[$past->id]['participant']);
        self::assertSame(['Ann'], array_values(array_filter(array_column($rows, 'participant'), static fn (mixed $participant): bool => \is_string($participant) && !str_starts_with($participant, 'erased-'))));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('ann')));
        self::assertArrayHasKey('registrations', $this->privacy->export(DataSubject::fromString('Ann')));

        self::assertEquals($report, $this->privacy->erase(DataSubject::fromString('ann')));
        self::assertCount($before + 1, $this->events->events);
    }

    public function testRegistrationsAreSavedTogether(): void
    {
        $registrations = new DoctrineRegistrationRepository($this->entityManager);
        $session = $this->workshops->schedule($this->workshops->createWorkshop('Dice making')->id, $this->at('2026-12-20 13:00'), $this->at('2026-12-20 16:00'), 'America/Toronto', 12);

        $registrations->saveAll([Registration::confirmed($session, 'zoe', 1, $this->clock->now())]);

        self::assertCount(1, $registrations->ofParticipant('zoe'));
    }

    /**
     * Of `ann`, a registration to a session past, one cancelled and one to a session to come; of `Ann`, one to that
     * session.
     *
     * @return array{Registration, Registration, Registration}
     */
    private function registrations(): array
    {
        $workshop = $this->workshops->createWorkshop('Dice making');
        $past = $this->workshops->schedule($workshop->id, $this->at('2026-12-05 13:00'), $this->at('2026-12-05 16:00'), 'America/Toronto', 12);
        $coming = $this->workshops->schedule($workshop->id, $this->at('2026-12-20 13:00'), $this->at('2026-12-20 16:00'), 'America/Toronto', 12);
        $first = $this->workshops->register($past->id, 'ann', 2);
        $this->clock->sleep(1);
        $second = $this->workshops->register($coming->id, 'ann');
        $this->clock->sleep(1);
        $this->workshops->cancel($second->id);
        $this->clock->sleep(1);
        $third = $this->workshops->register($coming->id, 'ann', 3);
        $this->workshops->register($coming->id, 'Ann');
        $this->clock->modify('2026-12-05 18:00:00');

        return [$first, $second, $third];
    }

    private function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment.' America/Toronto');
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
