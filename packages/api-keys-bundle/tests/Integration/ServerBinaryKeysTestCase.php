<?php

declare(strict_types=1);

namespace Phil\ApiKeysBundle\Tests\Integration;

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
use Phil\ApiKeysBundle\Domain\Model\ApiToken;
use Phil\ApiKeysBundle\Domain\Token\TokenOwner;
use Phil\ApiKeysBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ApiKeysBundle\Infrastructure\Doctrine\DoctrineApiTokenRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the tokens of `Ann`, `ann`, `ánn` and `Ann` followed by a space stay apart.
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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_api_token']);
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

        $tokens = new DoctrineApiTokenRepository($entityManager);
        $now = $this->at('2026-12-03');
        $ids = static fn (string $owner): array => array_map(
            static fn (array $found): array => array_map(static fn (ApiToken $token): string => $token->id(), $found),
            [$tokens->find(TokenOwner::user($owner), 10), $tokens->active(TokenOwner::user($owner), $now, 10)],
        );

        foreach (['ann', 'ánn', 'Ann '] as $owner) {
            self::assertSame([[], []], $ids($owner), $owner);
        }

        $tokens->save($this->token('CCCCCCCCCCCC', 'ann'), $this->token('DDDDDDDDDDDD', 'ann '));
        $entityManager->clear();

        self::assertSame([['AAAAAAAAAAAA'], ['AAAAAAAAAAAA']], $ids('Ann'));
        self::assertSame([['CCCCCCCCCCCC'], ['CCCCCCCCCCCC']], $ids('ann'));
        self::assertSame([['DDDDDDDDDDDD'], ['DDDDDDDDDDDD']], $ids('ann '));
        self::assertCount(4, $tokens->find(null, 10));
    }

    /**
     * Rows written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $entityManager->persist($this->token('AAAAAAAAAAAA', 'Ann'));
        $entityManager->persist($this->token('BBBBBBBBBBBB', 'bob'));

        $entityManager->flush();
        $entityManager->clear();
    }

    private function token(string $id, string $owner): ApiToken
    {
        return ApiToken::issue($id, $owner, 'Deploy', [], str_repeat('f', 64), $this->at('2026-12-01'), $this->at('2027-12-01'));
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
