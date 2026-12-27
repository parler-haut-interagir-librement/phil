<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\SchemaValidator;
use Override;
use Phil\MenuBuilderUi\Domain\Exception\MenuConflict;
use Phil\MenuBuilderUi\Domain\Model\StoredOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBuilderUi\Infrastructure\Doctrine\DoctrineOutlineRepository;
use PHPUnit\Framework\TestCase;

/**
 * The outlines on a database whose table is created from the mapping.
 */
abstract class RepositoryTestCase extends TestCase
{
    protected EntityManager $entityManager;

    protected DoctrineOutlineRepository $outlines;

    /**
     * The URL of the database, the test skipped when there is none.
     */
    abstract protected function url(): string;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager(self::connect($this->url()), $configuration);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $tool = new SchemaTool($this->entityManager);
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $this->outlines = new DoctrineOutlineRepository($this->entityManager);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    public static function connect(string $url): Connection
    {
        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite'])->parse($url));
    }

    public function testTheTableIsTheOneOfTheMapping(): void
    {
        // The server is shared with the tests of other packages, whose tables no mapping here declares.
        $this->entityManager->getConnection()->getConfiguration()->setSchemaAssetsFilter(static fn (string $name): bool => 1 === preg_match('/^(public\.)?phil_menu_outline$/', $name));
        $validator = new SchemaValidator($this->entityManager);

        self::assertSame([], $validator->validateMapping());
        self::assertSame([], $validator->getUpdateSchemaList());
    }

    public function testTheRevisionsAlwaysGoUp(): void
    {
        $first = $this->outline('a');
        $second = $this->outline('b');

        self::assertNull($this->outlines->find('main'));
        self::assertSame(1, $this->outlines->write('main', $first, 0, new DateTimeImmutable('2026-12-25 23:30:00 America/Toronto')));

        $stored = $this->outlines->find('main');
        self::assertEquals(['main', $first, 1], [$stored?->menu(), $stored?->outline(), $stored?->revision()]);
        $this->assertInstanceOf(StoredOutline::class, $stored);
        self::assertSame('2026-12-26T04:30:00+00:00', $stored->updatedAt()->format('c'));

        self::assertSame(2, $this->outlines->write('main', null, 1, new DateTimeImmutable()));
        self::assertEquals([null, 2], [$this->outlines->find('main')?->outline(), $this->outlines->find('main')?->revision()]);

        self::assertSame(3, $this->outlines->write('main', $second, 2, new DateTimeImmutable()));
        self::assertEquals($second, $this->outlines->find('main')?->outline());
        self::assertNull($this->outlines->find('footer'));
    }

    public function testAWriteOverAnotherRevisionIsAConflictAndChangesNothing(): void
    {
        $this->outlines->write('main', $this->outline('a'), 0, new DateTimeImmutable());
        $this->outlines->write('main', $this->outline('b'), 1, new DateTimeImmutable());

        $this->outlines->write('footer', $this->outline('f'), 0, new DateTimeImmutable());
        $this->outlines->write('footer', $this->outline('g'), 1, new DateTimeImmutable());

        foreach ([0, 1, 3, 2_147_483_646] as $revision) {
            $this->assertConflict($revision);
        }

        self::assertTrue($this->entityManager->isOpen());
        self::assertEquals([$this->outline('b'), 2], [$this->outlines->find('main')?->outline(), $this->outlines->find('main')?->revision()]);
        self::assertSame(3, $this->outlines->write('main', null, 2, new DateTimeImmutable()));
        self::assertEquals([$this->outline('g'), 2], [$this->outlines->find('footer')?->outline(), $this->outlines->find('footer')?->revision()], 'Another menu at the same revision is left alone.');
    }

    public function testAConflictLeavesTheTransactionOfTheApplicationUsable(): void
    {
        $connection = $this->entityManager->getConnection();
        $this->outlines->write('main', $this->outline('a'), 0, new DateTimeImmutable());
        $connection->beginTransaction();
        $this->assertConflict(0);
        $this->outlines->write('footer', $this->outline('b'), 0, new DateTimeImmutable());
        $connection->commit();

        self::assertSame(1, $this->outlines->find('footer')?->revision());
    }

    public function testTheLongestMenuIsKept(): void
    {
        $labels = [];

        for ($number = 0; $number < OutlineEntry::MAX_LOCALES; ++$number) {
            $labels['en_'.$number] = str_repeat('🎲', OutlineEntry::MAX_LABEL);
        }

        $outline = MenuOutline::of(...array_map(static fn (int $number): OutlineEntry => OutlineEntry::of('e'.$number, $labels, 'home'), range(1, MenuOutline::MAX_ENTRIES)));
        $this->outlines->write('main', $outline, 0, new DateTimeImmutable());

        self::assertEquals($outline, $this->outlines->find('main')?->outline());
    }

    protected function assertConflict(int $revision): void
    {
        $conflict = null;

        try {
            $this->outlines->write('main', null, $revision, new DateTimeImmutable());
        } catch (MenuConflict $menuConflict) {
            $conflict = $menuConflict;
        }

        self::assertInstanceOf(MenuConflict::class, $conflict);
    }

    protected function outline(string $key): MenuOutline
    {
        return MenuOutline::of(OutlineEntry::of($key, ['en' => 'Home', 'fr' => 'Été'], 'home'));
    }
}
