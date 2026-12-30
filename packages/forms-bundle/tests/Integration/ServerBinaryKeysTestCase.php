<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\FormsBundle\Application\HmacEmailDigester;
use Phil\FormsBundle\Application\Submissions;
use Phil\FormsBundle\Domain\Exception\AlreadySent;
use Phil\FormsBundle\Domain\Field\FieldType;
use Phil\FormsBundle\Domain\Model\Form;
use Phil\FormsBundle\Domain\ValueObject\Field;
use Phil\FormsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\FormsBundle\Infrastructure\Doctrine\DoctrineFormRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The tables the ORM generates on a real server read from the environment: the forms `Doc-A`, `doc-a`, `DOC-A` and `dóc-a` are four forms, each found by its own key only.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    /**
     * Keys that differ only by case or by an accent.
     */
    protected const array KEYS = ['Doc-A', 'doc-a', 'DOC-A', 'dóc-a'];

    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testKeysThatDifferByCaseOrAccentAreKeptApart(): void
    {
        $connection = $this->connection();
        $this->createTables($this->schema(true));

        foreach (self::KEYS as $i => $value) {
            $connection->insert('phil_form', ['id' => \sprintf('00000000-0000-7000-8000-%012d', $i), 'form_key' => $value, 'title' => 'Doc', 'fields' => '[]', 'recipients' => '[]', 'retention_days' => 30, 'is_open' => true, 'notifications' => '[]'], ['is_open' => 'boolean']);
        }

        foreach (self::KEYS as $value) {
            self::assertSame([$value], $connection->fetchFirstColumn('SELECT form_key FROM phil_form WHERE form_key = ?', [$value]), $value);
        }
    }

    public function testThePageSentTwiceKeepsOneEntryAndOnePlace(): void
    {
        $this->createTables($this->schema(true));
        $form = Form::create('atelier', 'Atelier', [Field::of('session', 'Séance', FieldType::Choice, choices: ['Matin'], capacities: ['Matin' => 5])]);
        new DoctrineFormRepository($this->entityManager(true))->save($form);

        foreach (['key', 'KEY', 'key'] as $i => $sentKey) {
            // Each request has its own entity manager.
            $repository = new DoctrineFormRepository($this->entityManager(true));
            $theirs = $repository->byKey('atelier');
            self::assertNotNull($theirs);
            $submissions = new Submissions($repository, new MockClock('2026-11-01'), new HmacEmailDigester('secret'), places: $repository);

            try {
                $submissions->submit($theirs, ['session' => 'Matin'], sentKey: $sentKey);
                self::assertLessThan(2, $i, 'the third repeats the first');
            } catch (AlreadySent) {
                self::assertSame(2, $i);
            }

            self::assertTrue($repository->wasSent($sentKey));
            self::assertFalse($repository->wasSent('Key'));
        }

        $repository = new DoctrineFormRepository($this->entityManager(true));
        self::assertSame(2, $repository->taken($form, 'session', 'Matin'));
        self::assertSame(['KEY', 'key'], $this->sorted($this->connection()->fetchFirstColumn('SELECT sent_key FROM phil_form_entry')));
    }

    /**
     * @param list<mixed> $values
     *
     * @return list<mixed>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    protected function connection(): Connection
    {
        if ($this->connection instanceof Connection) {
            return $this->connection;
        }

        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        return $this->connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }

    /**
     * The schema of the bundle's tables, with the listener as the bundle registers it, or without it as before.
     */
    protected function schema(bool $listening): Schema
    {
        $entityManager = $this->entityManager($listening);

        return new SchemaTool($entityManager)->getSchemaFromMetadata(array_map($entityManager->getClassMetadata(...), array_keys(BinaryKeysListener::FIELDS)));
    }

    private function entityManager(bool $listening): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager($this->connection(), $config);

        if ($listening) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());
        }

        return $entityManager;
    }

    /**
     * The bundle's tables, created afresh: only those, since the server is shared with the tests of other packages.
     */
    protected function createTables(Schema $schema): void
    {
        $connection = $this->connection();
        $manager = $connection->createSchemaManager();

        foreach (array_reverse($schema->getTables()) as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS '.$table->getObjectName()->toString());
        }

        foreach ($schema->getTables() as $table) {
            $manager->createTable($table);
        }
    }
}
