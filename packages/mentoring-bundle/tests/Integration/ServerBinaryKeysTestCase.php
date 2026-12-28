<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\MentoringBundle\Domain\Model\Meeting;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Note;
use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\Role;
use Phil\MentoringBundle\Domain\Status\Visibility;
use Phil\MentoringBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineMeetingRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineMentorshipRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineNoteRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineProfileRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the profiles, the mentorships and the notes of `Ann`, `ann`, `ánn` and `Ann` followed by a space stay
 * apart.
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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_mentoring_mentorship', 'phil_mentoring_meeting', 'phil_mentoring_note', 'phil_mentoring_profile']);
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

        $profiles = new DoctrineProfileRepository($entityManager);
        $mentorships = new DoctrineMentorshipRepository($entityManager);
        $meetings = new DoctrineMeetingRepository($entityManager);
        $notes = new DoctrineNoteRepository($entityManager);
        $program = $entityManager->getRepository(Program::class)->findOneBy([]) ?? self::fail('The program is gone.');
        $kept = $mentorships->live($program, 'Ann', 'Bob') ?? self::fail('The mentorship is gone.');

        foreach (['ann', 'ánn', 'Ann '] as $person) {
            self::assertNull($profiles->find($program, $person, Role::Mentor), $person);
            self::assertNull($mentorships->live($program, $person, 'Bob'), $person);
            self::assertSame([[], [], [], [], [], [], 0], [$profiles->ofParticipant($person), $mentorships->ofParticipant($person, 10), $mentorships->involving($person, 10), $meetings->involving($person, 10), $notes->writtenBy($person, 10), $notes->readBy($kept, $person, 10), $notes->removeByAuthor($person)], $person);
        }

        foreach (['bob', 'Bob '] as $person) {
            self::assertNull($mentorships->live($program, 'Ann', $person), $person);
            self::assertNull($mentorships->liveOfMentee($program, $person), $person);
            self::assertSame([[], [], []], [$mentorships->ofParticipant($person, 10), $mentorships->involving($person, 10), $meetings->involving($person, 10)], $person);
        }

        $at = $this->at('2026-12-02');
        $profiles->save(Profile::declare($program, 'ann', Role::Mentor, ['php'], ['fr'], 2, $at));
        $other = Mentorship::propose($program, 'ann', 'bob', $at);
        $mentorships->save($other);
        $notes->save(Note::write($other, 'ann', Visibility::Private, 'Another note.', $at));
        $mentorships->save(Mentorship::propose($program, 'Ann ', 'eve', $at));
        $entityManager->clear();

        self::assertSame([1, 1], [$mentorships->liveCounts($program, ['Ann', 'ann'])['Ann'] ?? null, $mentorships->liveCounts($program, ['Ann', 'ann'])['ann'] ?? null]);
        self::assertSame(['Ann', 'ann'], [$profiles->find($program, 'Ann', Role::Mentor)?->participant(), $profiles->find($program, 'ann', Role::Mentor)?->participant()]);
        self::assertSame(1, $notes->removeByAuthor('ann'));
        self::assertSame([[], 1, 1, 1], [$notes->writtenBy('ann', 10), \count($notes->writtenBy('Ann', 10)), \count($mentorships->ofParticipant('Ann', 10)), \count($profiles->ofParticipant('Ann'))]);
        self::assertSame([1, 1], [\count($mentorships->involving('Ann', 10)), \count($meetings->involving('Ann', 10))]);
    }

    /**
     * The rows, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $program = Program::create('Coding', $at);
        $mentorship = Mentorship::propose($program, 'Ann', 'Bob', $at);

        foreach ([$program, $mentorship, Profile::declare($program, 'Ann', Role::Mentor, ['php'], ['fr'], 2, $at), Note::write($mentorship, 'Ann', Visibility::Private, 'A note.', $at), Meeting::held($mentorship, $at->modify('-1 hour'), $at, $at)] as $entity) {
            $entityManager->persist($entity);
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

        $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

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
