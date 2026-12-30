<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\ForumBundle\Domain\FormerText;
use Phil\ForumBundle\Domain\Model\Post;
use Phil\ForumBundle\Domain\Model\Thread;
use Phil\ForumBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ForumBundle\Tests\Unit\Fixture\DoctrineStore;
use PHPUnit\Framework\TestCase;

/**
 * An install of the version before, on a real server read from the environment, brought to the history of its texts by
 * the statements `doctrine:migrations:diff` writes: every row stays, and its next revision keeps the text it held.
 */
abstract class ServerHistoryTestCase extends TestCase
{
    private const string THREAD = '01JKT00000000000000000000A';

    private const string POST = '01JKP00000000000000000000A';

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

        foreach (['phil_forum_thread', 'phil_forum_post'] as $table) {
            foreach (['edited_by', 'version_number', 'version_frozen'] as $column) {
                $connection->executeStatement(\sprintf('ALTER TABLE %s DROP COLUMN %s', $table, $column));
            }
        }

        $at = '2026-12-01 10:00:00';
        $connection->insert('phil_forum_thread', ['id' => self::THREAD, 'forum_key' => 'news', 'author' => 'ana', 'title' => 'A thread', 'body' => 'Its text.', 'tags' => '[]', 'created_at' => $at, 'last_activity_at' => $at, 'key_refreshed_at' => $at, 'key_refresh_until' => $at, 'hot_key' => 0, 'pinned' => 0, 'reply_count' => 1, 'upvotes' => 0, 'visibility' => 'visible']);
        $connection->insert('phil_forum_post', ['id' => self::POST, 'thread_id' => self::THREAD, 'author' => 'bob', 'body' => 'One.', 'created_at' => $at, 'edited_at' => $at, 'upvotes' => 0, 'visibility' => 'visible']);

        $rows = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative(\sprintf('SELECT id, author, body, created_at, edited_at FROM %s ORDER BY body', $table)), ['phil_forum_thread', 'phil_forum_post']);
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
        $post = $store->findPost(self::POST);
        $thread = $store->find(self::THREAD);
        self::assertInstanceOf(Post::class, $post);
        self::assertInstanceOf(Thread::class, $thread);
        self::assertSame(['bob', null, 1, false], [$post->versionAuthor(), $post->editedBy(), $post->versionNumber(), $post->isVersionFrozen()]);

        $now = new DateTimeImmutable('2026-12-30 10:00 UTC');
        $store->revise($post, static fn (): bool => $post->revise('Two. Été 🎲', 'mod', $now));
        $store->revise($post, static fn (): bool => $post->revise('Three.', 'bob', $now));
        $store->revise($thread, static fn (): bool => $thread->revise('Another title', null, 'Its text.', [], 'ana', $now));
        self::assertFalse($store->isAnswered($post));
        self::assertTrue($store->isAnswered($thread));
        $entityManager->clear();

        $written = $store->writtenBy('bob');
        self::assertCount(1, $written);
        self::assertSame([['mod', 'Two. Été 🎲', '2026-12-30 10:00'], ['bob', 'One.', '2026-12-01 10:00']], array_map(static fn (FormerText $text): array => [$text->author, $text->body, $text->writtenAt?->format('Y-m-d H:i')], $written[0][1]));
        self::assertSame([], $store->writtenBy('Bob'));

        self::assertSame([1, 1], [$store->reassign('bob', 'ghost'), $store->reassign('ana', 'ghost')]);
        self::assertEquals(0, $connection->fetchOne('SELECT COUNT(*) FROM phil_record_version'));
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
        $this->connection->getConfiguration()->setSchemaAssetsFilter(static fn (string $name): bool => 1 === preg_match('/^(?:phil_forum_|phil_record_version)/', $name));

        $entityManager = new EntityManager($this->connection, $config);
        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());

        return $entityManager;
    }
}
