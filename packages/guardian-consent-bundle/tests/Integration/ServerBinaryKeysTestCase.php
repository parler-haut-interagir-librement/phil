<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Integration;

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
use Phil\GuardianConsent\Actor;
use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\ConsentProof;
use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Decision;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\Guardian;
use Phil\GuardianConsent\GuardianId;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\Minor;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineMinorStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineProofStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineRequestStore;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the age, the requests and the proofs of `Ann`, `ann` and `ánn` stay apart.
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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_guardian_consent_minor', 'phil_guardian_consent_proof', 'phil_guardian_consent_request']);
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

        [$minors, $requests, $proofs] = [new DoctrineMinorStore($entityManager), new DoctrineRequestStore($entityManager), new DoctrineProofStore($entityManager)];

        foreach (['ann', 'ánn'] as $value) {
            $member = new MemberId($value);
            self::assertNull($minors->get($member), $value);
            self::assertSame([[], []], [$requests->ofMember($member), $proofs->ofMember($member)], $value);
            self::assertSame(0, $proofs->removeMember($member), $value);
            $minors->remove($member);
        }

        foreach (['pat', 'pât'] as $value) {
            $guardian = new GuardianId($value);
            self::assertSame([[], []], [$requests->ofGuardian($guardian), $proofs->ofGuardian($guardian)], $value);
            self::assertSame(0, $proofs->forgetGuardian($guardian), $value);
        }

        $this->write($entityManager, 'ann', 'pat', 'C');

        foreach (['Ann', 'ann'] as $value) {
            $member = new MemberId($value);
            self::assertSame($value, $minors->get($member)?->member->value);
            self::assertSame([1, 1], [\count($requests->ofMember($member)), \count($proofs->ofMember($member))], $value);
        }

        self::assertSame([1, 1], [$proofs->forgetGuardian(new GuardianId('pat')), $proofs->removeMember(new MemberId('ann'))]);
        $minors->remove(new MemberId('ann'));

        self::assertNull($minors->get(new MemberId('ann')));
        self::assertSame('Ann', $minors->get(new MemberId('Ann'))?->member->value);
        self::assertCount(1, $proofs->ofMember(new MemberId('Ann')));
        self::assertCount(1, $proofs->ofGuardian(new GuardianId('Pat')));
    }

    public function testAnAttemptToTellAMemberIsClaimedOnce(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $minors = new DoctrineMinorStore($entityManager);
        $day = CalendarDate::fromString('2028-03-10');
        $names = static fn (): array => array_map(static fn (Minor $minor): string => $minor->member->value, $minors->dueForHandover($day, 10));

        foreach (['ann', 'bob', 'cat'] as $value) {
            $minors->save(new Minor(new MemberId($value), 'CA-QC', $day, $this->at('2026-12-01')));
        }

        $ann = $minors->dueForHandover($day, 1)[0];
        self::assertTrue($minors->claimHandover($ann, $this->at('2028-03-11')));
        self::assertFalse($minors->claimHandover($ann, $this->at('2028-03-12')));
        self::assertTrue($minors->claimHandover($minors->dueForHandover($day, 1)[0], $this->at('2028-03-10')));
        self::assertSame(['cat', 'bob', 'ann'], $names());

        self::assertTrue($minors->claimHandover($ann->withHandoverTried($this->at('2028-03-11')), $this->at('2028-03-12')));
        $minors->markHandoverNoticed($ann->member, $this->at('2028-03-11'));
        self::assertNull($minors->get($ann->member)?->handoverNoticedAt);
        $minors->markHandoverNoticed($ann->member, $this->at('2028-03-12'));
        self::assertSame(['cat', 'bob'], $names());
    }

    /**
     * Rows written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $this->write($entityManager, 'Ann', 'Pat', 'A');
        $this->write($entityManager, 'bob', 'Lee', 'B');

        $entityManager->flush();
        $entityManager->clear();
    }

    private function write(EntityManager $entityManager, string $member, string $guardian, string $letter): void
    {
        $id = str_repeat($letter, 21).'A';
        $at = $this->at('2026-12-01');
        [$memberId, $guardianId, $notice] = [new MemberId($member), new GuardianId($guardian), new NoticeVersion('2026-01')];
        new DoctrineMinorStore($entityManager)->save(new Minor($memberId, 'CA-QC', CalendarDate::fromString('2028-03-10'), $at));
        new DoctrineRequestStore($entityManager)->save(new ConsentRequest($id, $memberId, new Guardian($guardianId, 'parent@example.org'), [new Feature('messages')], $notice, $at, $this->at('2026-12-08'), 'hash'));
        new DoctrineProofStore($entityManager)->append(new ConsentProof($id, $memberId, new Feature('messages'), Decision::Granted, Actor::Guardian, $guardianId, $notice, null, $at));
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
