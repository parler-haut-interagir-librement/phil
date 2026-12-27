<?php

declare(strict_types=1);

namespace Phil\LibraryBundle\Tests\Integration;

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
use Phil\LibraryBundle\Application\CopyLookup;
use Phil\LibraryBundle\Domain\Model\Copy;
use Phil\LibraryBundle\Domain\Model\Loan;
use Phil\LibraryBundle\Domain\Model\Title;
use Phil\LibraryBundle\Domain\Status\TitleKind;
use Phil\LibraryBundle\Domain\ValueObject\Record;
use Phil\LibraryBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\LibraryBundle\Infrastructure\Doctrine\DoctrineCopyRepository;
use Phil\LibraryBundle\Infrastructure\Doctrine\DoctrineLoanRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the loans of `Ann` and of `ann` stay apart.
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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_library_copy', 'phil_library_loan', 'phil_library_title']);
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

        $loans = new DoctrineLoanRepository($entityManager);
        $late = $this->at('2026-12-09');

        self::assertSame([[], 0, false, 0], [$loans->ofMember('ann', 10), $loans->countOpen('ann'), $loans->hasOverdue('ann', $late), $loans->forgetMember('ann')]);
        self::assertSame([1, true], [$loans->countOpen('Ann'), $loans->hasOverdue('Ann', $late)]);

        $copies = new DoctrineCopyRepository($entityManager);
        $copy = $copies->byBarcode('G-3');
        self::assertInstanceOf(Copy::class, $copy);
        self::assertNull($copies->byBarcode('g-3'));
        self::assertSame($copy, new CopyLookup($copies)->find('g-3'));

        $copies->save(Copy::of($copy->title(), 'g-3', $this->at('2026-12-01')));
        self::assertSame(['g-3', 'G-3'], [$copies->byBarcode('g-3')?->barcode(), $copies->byBarcode('G-3')?->barcode()]);
        $loans->save(Loan::lend($copy, 'ann', $this->at('2026-12-08'), $this->at('2026-12-01')));

        self::assertSame([1, 1, 0, 1], [$loans->countOpen('ann'), $loans->forgetMember('ann'), $loans->countOpen('ann'), $loans->countOpen('Ann')]);
    }

    /**
     * The rows of `Ann` and of `bob`, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $title = Title::catalogue(new Record(TitleKind::Game, 'Azul'), $this->at('2026-12-01'));
        $entityManager->persist($title);

        foreach (['G-1' => 'Ann', 'G-2' => 'bob', 'G-3' => null] as $barcode => $member) {
            $copy = Copy::of($title, $barcode, $this->at('2026-12-01'));
            $entityManager->persist($copy);

            if (null !== $member) {
                $entityManager->persist(Loan::lend($copy, $member, $this->at('2026-12-08'), $this->at('2026-12-01')));
            }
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
