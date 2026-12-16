<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\ToolEvents;
use Override;
use Phil\Barcode\Gtin;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Model\ProductTranslation;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ProductCode;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\DbalGtinIndex;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\GtinIndexListener;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\RebuildGtinIndexCommand;
use Phil\DoctrineBehaviours\TranslationListener;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The GTIN index on a database, written by the listener as the ORM flushes the products, and rebuilt from the products
 * stored.
 */
abstract class GtinIndexTestCase extends TestCase
{
    protected const string EAN = '4006381333931';

    protected const string UPC = '036000291452';

    protected const string ISBN = '978-0-306-40615-7';

    protected const string ISBN_GTIN = '9780306406157';

    protected Connection $connection;

    protected EntityManager $entityManager;

    protected DbalGtinIndex $index;

    /**
     * The URL of the database, or `null` to skip.
     */
    abstract protected function url(): ?string;

    #[Override]
    protected function setUp(): void
    {
        $url = $this->url();

        if (null === $url) {
            self::markTestSkipped('No server is named for this test.');
        }

        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite'])->parse($url), $configuration);
        $this->entityManager = new EntityManager($this->connection, $configuration);
        $this->index = new DbalGtinIndex($this->connection, ['gtin', 'isbn']);
        $listener = new GtinIndexListener($this->index, $this->connection);
        $events = $this->entityManager->getEventManager();
        $events->addEventListener([Events::loadClassMetadata], new TranslationListener());
        $events->addEventListener([ToolEvents::postGenerateSchema, Events::postPersist, Events::postUpdate, Events::postRemove], $listener);

        $metadata = [$this->entityManager->getClassMetadata(Product::class), $this->entityManager->getClassMetadata(ProductTranslation::class)];
        $tool = new SchemaTool($this->entityManager);
        // A server keeps the tables of the previous run.
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    public function testTheSchemaToolCreatesTheTable(): void
    {
        self::assertTrue($this->connection->createSchemaManager()->tablesExist([DbalGtinIndex::TABLE]));
    }

    public function testAProductIsFoundByItsGtinWrittenAnyWay(): void
    {
        $this->store('DICE', ['gtin' => self::UPC]);

        self::assertSame(['DICE'], $this->index->skusOf(Gtin::fromString(self::UPC)));
        self::assertSame(['DICE'], $this->index->skusOf(Gtin::fromString('0'.self::UPC)));
        self::assertSame(['DICE'], $this->index->skusOf(Gtin::fromString('00'.self::UPC)));
        self::assertSame([], $this->index->skusOf(Gtin::fromString(self::EAN)));
    }

    public function testSpacesAndHyphensInAGtinAreIgnored(): void
    {
        $this->store('DICE', ['gtin' => '400-638-133-393-1']);
        $this->store('CUBE', ['gtin' => '0 36000 29145 2']);

        self::assertSame(['DICE'], $this->index->skusOf(Gtin::fromString(self::EAN)));
        self::assertSame(['CUBE'], $this->index->skusOf(Gtin::fromString(self::UPC)));
    }

    public function testEveryAttributeNamedIsRead(): void
    {
        $this->store('BOOK', ['gtin' => self::EAN, 'isbn' => self::ISBN]);
        $this->store('ZINE', ['isbn' => '0306406152']);

        self::assertSame(['BOOK'], $this->index->skusOf(Gtin::fromString(self::EAN)));
        self::assertSame(['BOOK', 'ZINE'], $this->index->skusOf(Gtin::fromString(self::ISBN_GTIN)));
    }

    public function testTheCodesOfAProductAreIndexedBesideItsAttributes(): void
    {
        $product = $this->product('BOOK', ['gtin' => self::EAN]);
        $product->identifyBy(ProductCode::isbn(self::ISBN), ProductCode::upc(self::UPC));

        $this->entityManager->persist($product);
        $this->entityManager->flush();

        self::assertSame(['BOOK'], $this->index->skusOf(Gtin::fromString(self::EAN)));
        self::assertSame(['BOOK'], $this->index->skusOf(Gtin::fromString(self::ISBN_GTIN)));
        self::assertSame(['BOOK'], $this->index->skusOf(Gtin::fromString(self::UPC)));

        $product->identifyBy(ProductCode::ean(self::ISBN_GTIN));
        $this->entityManager->flush();
        self::assertSame([], $this->index->skusOf(Gtin::fromString(self::UPC)));

        $this->connection->executeStatement('DELETE FROM '.DbalGtinIndex::TABLE);
        self::assertSame(1, $this->index->rebuild());
        self::assertSame(['BOOK'], $this->index->skusOf(Gtin::fromString(self::ISBN_GTIN)));
        self::assertSame([], $this->index->skusOf(Gtin::fromString(self::UPC)));
    }

    public function testAGtinGivenTwiceIsIndexedOnce(): void
    {
        $this->store('BOOK', ['gtin' => self::ISBN_GTIN, 'isbn' => self::ISBN]);

        self::assertSame(['BOOK'], $this->index->skusOf(Gtin::fromString(self::ISBN_GTIN)));
    }

    public function testWhatIsNoGtinIsLeftOut(): void
    {
        $this->store('DICE', ['gtin' => '4006381333932', 'isbn' => 'none', 'ean' => self::EAN]);

        self::assertSame([], $this->connection->fetchFirstColumn('SELECT sku FROM '.DbalGtinIndex::TABLE));
    }

    public function testSkusThatDifferOnlyByCaseAreToldApart(): void
    {
        $this->index->index('DICE', ['gtin' => self::EAN]);
        $this->index->index('dice', ['gtin' => self::EAN]);
        $this->index->forget('Dice');

        self::assertEqualsCanonicalizing(['DICE', 'dice'], $this->index->skusOf(Gtin::fromString(self::EAN)));

        $this->index->forget('dice');

        self::assertSame(['DICE'], $this->index->skusOf(Gtin::fromString(self::EAN)));
    }

    public function testAChangedAttributeMovesTheProduct(): void
    {
        $product = $this->store('DICE', ['gtin' => self::EAN]);
        $product->describe('gtin', self::UPC);

        $this->entityManager->flush();

        self::assertSame([], $this->index->skusOf(Gtin::fromString(self::EAN)));
        self::assertSame(['DICE'], $this->index->skusOf(Gtin::fromString(self::UPC)));

        $product->describe('gtin', null);
        $this->entityManager->flush();

        self::assertSame([], $this->index->skusOf(Gtin::fromString(self::UPC)));
    }

    public function testARemovedProductIsForgotten(): void
    {
        $product = $this->store('DICE', ['gtin' => self::EAN]);
        $this->store('CUBE', ['gtin' => self::EAN]);
        $this->entityManager->remove($product);
        $this->entityManager->flush();

        self::assertSame(['CUBE'], $this->index->skusOf(Gtin::fromString(self::EAN)));
    }

    public function testTheListenerLeavesOtherEntitiesAlone(): void
    {
        $this->store('DICE', ['gtin' => self::EAN]);
        $listener = new GtinIndexListener($this->index, $this->connection);
        $listener->postPersist(new PostPersistEventArgs(new stdClass(), $this->entityManager));
        $listener->postUpdate(new PostUpdateEventArgs(new stdClass(), $this->entityManager));
        $listener->postRemove(new PostRemoveEventArgs(new stdClass(), $this->entityManager));

        self::assertSame(['DICE'], $this->index->skusOf(Gtin::fromString(self::EAN)));
    }

    public function testAProductIsIndexedOnceUnderAGtin(): void
    {
        $this->store('DICE', ['gtin' => self::EAN]);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->connection->insert(DbalGtinIndex::TABLE, ['gtin' => Gtin::fromString(self::EAN)->value, 'sku' => 'DICE']);
    }

    public function testTheIndexIsRebuiltFromTheProductsStoredInBatches(): void
    {
        for ($number = 1; $number <= 501; ++$number) {
            $this->entityManager->persist($this->product(\sprintf('P%04d', $number), ['gtin' => self::EAN]));
        }

        $coded = $this->product('Q-CODED', ['colour' => 'red']);
        $coded->identifyBy(ProductCode::isbn(self::ISBN));

        $this->entityManager->persist($coded);
        $this->entityManager->persist($this->product('Q-NONE', ['colour' => 'red']));
        $this->entityManager->persist($this->product('Q-SECOND', ['colour' => 'red', 'gtin' => self::UPC]));
        $this->entityManager->flush();

        $this->connection->update('phil_commerce_catalog_product', ['attributes' => '{"gtin": 36000291452}'], ['sku' => 'Q-NONE']);
        $this->connection->executeStatement('DELETE FROM '.DbalGtinIndex::TABLE);
        $this->connection->insert(DbalGtinIndex::TABLE, ['gtin' => Gtin::fromString(self::ISBN_GTIN)->value, 'sku' => 'GONE']);

        self::assertSame(503, $this->index->rebuild());
        $skus = $this->index->skusOf(Gtin::fromString(self::EAN));
        self::assertCount(501, $skus);
        self::assertSame(['P0001', 'P0500', 'P0501'], [$skus[0], $skus[499], $skus[500]]);
        self::assertSame(['Q-SECOND'], $this->index->skusOf(Gtin::fromString(self::UPC)));
        self::assertSame(['Q-CODED'], $this->index->skusOf(Gtin::fromString(self::ISBN_GTIN)));
    }

    public function testTheCommandRebuildsTheIndex(): void
    {
        $this->store('DICE', ['gtin' => self::EAN]);
        $this->connection->executeStatement('DELETE FROM '.DbalGtinIndex::TABLE);
        $output = new BufferedOutput();

        self::assertSame(Command::SUCCESS, new RebuildGtinIndexCommand($this->index)(new SymfonyStyle(new ArrayInput([]), $output)));
        self::assertStringContainsString('1 products indexed by their GTIN.', $output->fetch());
        self::assertSame(['DICE'], $this->index->skusOf(Gtin::fromString(self::EAN)));
    }

    public function testTheGtinAttributeIsTheDefault(): void
    {
        $index = new DbalGtinIndex($this->connection);
        $index->index('DICE', ['gtin' => self::EAN, 'isbn' => self::ISBN]);

        self::assertSame(['DICE'], $index->skusOf(Gtin::fromString(self::EAN)));
        self::assertSame([], $index->skusOf(Gtin::fromString(self::ISBN_GTIN)));
    }

    public function testATableAlreadyThereIsKept(): void
    {
        $schema = DbalGtinIndex::configure(Schema::editor()->create());

        self::assertSame($schema, DbalGtinIndex::configure($schema));
    }

    public function testTheSkuComparesByteByByteOnMysql(): void
    {
        $mysql = DbalGtinIndex::configure(Schema::editor()->create(), new MySQLPlatform())->getTable(DbalGtinIndex::TABLE);
        $sqlite = DbalGtinIndex::configure(Schema::editor()->create(), new SQLitePlatform())->getTable(DbalGtinIndex::TABLE);

        self::assertSame('utf8mb4_bin', $mysql->getColumn('sku')->getCollation());
        self::assertSame('utf8mb4', $mysql->getColumn('sku')->getCharset());
        self::assertNull($sqlite->getColumn('sku')->getCollation());
        self::assertTrue($sqlite->getColumn('gtin')->getFixed());
        self::assertSame(14, $sqlite->getColumn('gtin')->getLength());
        self::assertSame(64, $sqlite->getColumn('sku')->getLength());
        self::assertTrue($sqlite->hasIndex('idx_phil_commerce_catalog_gtin_sku'));
    }

    public function testTheSchemaOfAnotherConnectionIsLeftAlone(): void
    {
        $other = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener = new GtinIndexListener(new DbalGtinIndex($other), $other);
        $schema = Schema::editor()->create();
        $event = new GenerateSchemaEventArgs($this->entityManager, $schema);
        $listener->postGenerateSchema($event);

        self::assertFalse($event->getSchema()->hasTable(DbalGtinIndex::TABLE));
    }

    /**
     * @param array<string, string> $attributes
     */
    protected function store(string $sku, array $attributes): Product
    {
        $product = $this->product($sku, $attributes);
        $this->entityManager->persist($product);
        $this->entityManager->flush();

        return $product;
    }

    /**
     * @param array<string, string> $attributes
     */
    protected function product(string $sku, array $attributes): Product
    {
        $product = Product::create($sku, ProductKind::Physical, $sku, Money::of(1_000, Currency::of('CAD')), 'goods');

        foreach ($attributes as $name => $value) {
            $product->describe($name, $value);
        }

        return $product;
    }
}
