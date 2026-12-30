<?php

declare(strict_types=1);

namespace Phil\CommentsBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\CommentsBundle\Domain\Model\Comment;
use Phil\CommentsBundle\Domain\ValueObject\FormerText;
use Phil\CommentsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommentsBundle\Tests\Unit\Fixture\DoctrineStore;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\TestCase;

/**
 * An install of the version before, on a real server read from the environment, brought to the history of its texts by
 * the statements `doctrine:migrations:diff` writes: every row stays, and its next revision keeps the text it held.
 */
abstract class ServerHistoryTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeKeepsItsRowsThenItsFormerTexts(): void
    {
        $entityManager = $this->entityManager();
        $connection = $entityManager->getConnection();
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        // The tables as the version before had them.
        $connection->executeStatement('DROP TABLE phil_record_version');

        foreach (['phil_comment'] as $table) {
            foreach (['edited_by', 'version_number', 'version_frozen'] as $column) {
                $connection->executeStatement(\sprintf('ALTER TABLE %s DROP COLUMN %s', $table, $column));
            }
        }

        $at = '2026-12-01 10:00:00';
        $connection->insert('phil_comment_thread', ['id' => 't1', 'subject' => 'page:1', 'author' => 'user:bob', 'prefix' => '', 'suffix' => '', 'detached' => 0, 'status' => 'open', 'created_at' => $at]);
        $connection->insert('phil_comment', ['id' => 'c1', 'thread' => 't1', 'author' => 'user:bob', 'body' => 'One', 'created_at' => $at, 'edited_at' => $at]);
        $connection->insert('phil_comment', ['id' => 'C1', 'thread' => 't1', 'author' => 'user:Bob', 'body' => 'Other', 'created_at' => $at]);

        $rows = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative(\sprintf('SELECT id, author, body, created_at, edited_at FROM %s ORDER BY body', $table)), ['phil_comment']);
        $before = $rows();

        $statements = $tool->getUpdateSchemaSql($metadata);
        self::assertNotSame([], $statements);

        foreach ($statements as $statement) {
            self::assertStringNotContainsString('DROP', $statement);
            $connection->executeStatement($statement);
        }

        self::assertSame([], $tool->getUpdateSchemaSql($metadata));
        self::assertSame($before, $rows());

        $store = DoctrineStore::of($entityManager);
        $comment = $store->get('c1');
        $other = $store->get('C1');
        self::assertInstanceOf(Comment::class, $comment);
        self::assertInstanceOf(Comment::class, $other);
        self::assertSame(['user:bob', null, 1, false], [$comment->versionAuthor(), $comment->editedBy(), $comment->versionNumber(), $comment->isVersionFrozen()]);

        $now = new DateTimeImmutable('2026-12-30 10:00 UTC');
        $long = ResourceReference::of('user', str_repeat('m', 255));
        $store->edit($comment, static fn (): bool => $comment->edit('Two. Été 🎲', $long, $now));
        $store->edit($comment, static fn (): bool => $comment->edit('Three', $comment->author(), $now));
        self::assertSame([], $store->formerTexts($other, 9));
        $entityManager->clear();

        $written = $store->by(ResourceReference::of('user', 'bob'));
        self::assertCount(1, $written);
        self::assertSame([[$long->toString(), 'Two. Été 🎲'], ['user:bob', 'One']], array_map(static fn (FormerText $text): array => [$text->author?->toString(), $text->body], $written[0][1]));

        self::assertSame(1, $store->reassign(ResourceReference::of('user', 'bob'), ResourceReference::of('user', 'ghost')));
        self::assertEquals(0, $connection->fetchOne('SELECT COUNT(*) FROM phil_record_version'));
        self::assertSame(['user:Bob', 'user:ghost'], $connection->fetchFirstColumn("SELECT author FROM phil_comment WHERE thread = 't1' ORDER BY body"));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    private function entityManager(): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = ORMSetup::createAttributeMetadataConfig(DoctrineStore::paths(), true);
        $config->enableNativeLazyObjects(true);
        // The database of the tests holds the tables of other packages too: the comparison reads these only.
        $this->connection->getConfiguration()->setSchemaAssetsFilter(static fn (string $name): bool => 1 === preg_match('/^(?:phil_comment|phil_record_version)/', $name));

        $entityManager = new EntityManager($this->connection, $config);
        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());

        return $entityManager;
    }
}
