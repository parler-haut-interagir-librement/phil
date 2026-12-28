<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Integration;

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
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Domain\Model\AttachedMember;
use Phil\MembershipBundle\Domain\Model\Membership;
use Phil\MembershipBundle\Domain\Model\MembershipUse;
use Phil\MembershipBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MembershipBundle\Infrastructure\Doctrine\DoctrineMembershipRepository;
use Phil\MembershipBundle\Tests\Unit\Support\Levels;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the memberships, the attached members and the uses of `Ann`, `ann`, `ánn` and `Ann` followed by a space
 * stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    protected const string MEMBERSHIP = '01980000-0000-7000-8000-00000000000a';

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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_membership', 'phil_membership_attached', 'phil_membership_use']);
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

        $memberships = new DoctrineMembershipRepository($entityManager);
        $ids = static fn (array $found): array => array_map(static fn (Membership $membership): string => $membership->id, $found);

        foreach (['ann', 'ánn', 'Ann '] as $member) {
            self::assertSame([], $memberships->heldBy($member), $member);
        }

        foreach (['eve', 'éve', 'Eve '] as $member) {
            self::assertSame([], $memberships->attaching($member), $member);
        }

        foreach (['a-1', 'A-1 '] as $order) {
            self::assertSame([], $memberships->fromSource(Source::purchase($order)), $order);
        }

        $of = '01980000-0000-7000-8000-00000000000c';
        $memberships->add($this->membership($of, 'ann', 'a-1'));
        $memberships->add($this->membership('01980000-0000-7000-8000-00000000000d', 'Ann ', 'A-1 '));
        $memberships->attach(new AttachedMember(self::MEMBERSHIP, 'eve', $this->at('2026-12-02')));
        $memberships->addUse(new MembershipUse(self::MEMBERSHIP, 'visit-1', 'ann', $this->at('2026-12-02')));

        $entityManager->flush();
        $entityManager->clear();

        self::assertSame([[self::MEMBERSHIP], [$of]], [$ids($memberships->heldBy('Ann')), $ids($memberships->heldBy('ann'))]);
        self::assertSame([[self::MEMBERSHIP], [$of]], [$ids($memberships->fromSource(Source::purchase('A-1'))), $ids($memberships->fromSource(Source::purchase('a-1')))]);
        self::assertSame([[self::MEMBERSHIP], [self::MEMBERSHIP]], [$ids($memberships->attaching('Eve')), $ids($memberships->attaching('eve'))]);
        self::assertCount(2, $memberships->usesOf(self::MEMBERSHIP));
        self::assertSame(['Ann', 'Ann ', 'Eve', 'ann', 'bob', 'eve'], $memberships->inGoodStandingAt($this->at('2026-12-03'), 10));
        self::assertSame(6, $memberships->countInGoodStandingAt($this->at('2026-12-03')));
    }

    /**
     * Rows written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $entityManager->persist($this->membership(self::MEMBERSHIP, 'Ann', 'A-1'));
        $entityManager->persist($this->membership('01980000-0000-7000-8000-00000000000b', 'bob', 'B-1'));
        $entityManager->persist(new AttachedMember(self::MEMBERSHIP, 'Eve', $this->at('2026-12-01')));
        $entityManager->persist(new MembershipUse(self::MEMBERSHIP, 'Visit-1', 'Ann', $this->at('2026-12-01')));

        $entityManager->flush();
        $entityManager->clear();
    }

    private function membership(string $id, string $member, string $order): Membership
    {
        return Membership::grant($id, $member, Levels::individual(), Source::purchase($order), $this->at('2026-12-01'), $this->at('2027-12-01'), substr(hash('sha256', $id), 0, 32));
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
