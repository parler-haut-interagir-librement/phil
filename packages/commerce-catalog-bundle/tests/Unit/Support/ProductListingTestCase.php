<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Support;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use InvalidArgumentException;
use JsonException;
use Override;
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceCatalogBundle\Application\ListedProduct;
use Phil\CommerceCatalogBundle\Application\ProductPage;
use Phil\CommerceCatalogBundle\Application\StruckPrices;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Model\ProductTranslation;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Audience;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ReferencePrice;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;
use Phil\CommerceCatalogBundle\Infrastructure\Doctrine\DbalProductListing;
use Phil\DoctrineBehaviours\TranslationListener;
use Phil\LocaleDimensions\DeclaredLocales;
use Phil\LocaleDimensions\Locale;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SortDirection;

/**
 * The products a channel lists, read page by page on a database: the selection, the offer of a product and of its
 * family, the cursor, the names in a locale.
 *
 * | SKU | Channels | Offer |
 * |---|---|---|
 * | A-DICE | all | full, attributes and a French name |
 * | B-HIDDEN | all | hidden |
 * | C-SHOWN | web | listed, not orderable, an English name |
 * | D-STORE | store | full |
 * | E-WITHDRAWN | all | full, withdrawn |
 * | W-ANNOUNCED | fair | listed, neither orderable nor priced |
 * | W-UNLISTED | fair | by its direct link only |
 * | W-HAT, W-HAT-M | fair | a family by its direct link only, its variant full |
 * | W-MUG, W-MUG-M | fair | a family listed, neither orderable nor priced, its variant full |
 * | SHIRT | all | listed, not orderable, a family of sizes |
 * | SHIRT-M, SHIRT-S | all | full variants, SHIRT-S with an empty French name |
 * | Z-ORPHAN | all | full, a variant of a family not stored |
 */
abstract class ProductListingTestCase extends TestCase
{
    private EntityManager $entityManager;

    private DbalProductListing $listing;

    private QueryLog $queries;

    /**
     * The URL of the database, or `null` to skip.
     */
    abstract protected function url(): ?string;

    #[Override]
    protected function setUp(): void
    {
        $url = $this->url();
        $this->queries = new QueryLog();

        if (null === $url) {
            self::markTestSkipped('No server is named for this test.');
        }

        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $configuration->setMiddlewares([new Middleware($this->queries)]);

        $connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite'])->parse($url), $configuration);
        $this->entityManager = new EntityManager($connection, $configuration);
        $this->entityManager->getEventManager()->addEventListener([Events::loadClassMetadata], new TranslationListener());

        $metadata = [$this->entityManager->getClassMetadata(Product::class), $this->entityManager->getClassMetadata(ProductTranslation::class)];
        $tool = new SchemaTool($this->entityManager);
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $this->listing = new DbalProductListing($connection, DeclaredLocales::fromArray(['fr' => ['en'], 'en' => []]));
        $this->catalogue();
        $this->queries->clear();
    }

    public function testWithoutAChannelOnlyWhatEveryChannelSellsIsListed(): void
    {
        $page = $this->listing->page(null, limit: 20);

        self::assertSame(['A-DICE', 'SHIRT', 'SHIRT-M', 'SHIRT-S'], $this->skus($page));
        self::assertNull($page->next);
    }

    public function testAChannelListsItsSelectionWithTheStrictestOffer(): void
    {
        $page = $this->listing->page('web', limit: 20);
        $notOrderable = Offer::of(Visibility::Listed, false);

        self::assertSame(['A-DICE', 'C-SHOWN', 'SHIRT', 'SHIRT-M', 'SHIRT-S'], $this->skus($page));
        self::assertEquals([Offer::full(), $notOrderable, $notOrderable, $notOrderable, $notOrderable], $this->offers($page));
        self::assertSame(['A-DICE', 'C-SHOWN', 'SHIRT-M', 'SHIRT-S'], $this->skus($this->listing->page('web', limit: 20, families: false)));
    }

    public function testWhatOnlyItsLinkReachesIsNeverListed(): void
    {
        $page = $this->listing->page('fair', limit: 20);
        $announced = Offer::of(Visibility::Listed, false, false);

        self::assertSame(['A-DICE', 'SHIRT', 'SHIRT-M', 'SHIRT-S', 'W-ANNOUNCED', 'W-MUG', 'W-MUG-M'], $this->skus($page));
        self::assertEquals([$announced, $announced, $announced], \array_slice($this->offers($page), 4, 3));
    }

    /**
     * A row that says orderable without its price, written by hand, is read as an offer never orderable.
     */
    public function testARowOrderableWithoutItsPriceIsReadAsNotOrderable(): void
    {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE '.DbalProductListing::TABLE.' SET orderable = :yes WHERE sku IN (:skus)',
            ['yes' => true, 'skus' => ['W-ANNOUNCED', 'W-MUG']],
            ['yes' => ParameterType::BOOLEAN, 'skus' => ArrayParameterType::STRING],
        );
        $announced = Offer::of(Visibility::Listed, false, false);

        self::assertEquals([$announced, $announced, $announced], \array_slice($this->offers($this->listing->page('fair', limit: 20)), 4, 3));
    }

    /**
     * A sub-family is never listed; its variants are, while it is active, sold through the channel and listed, with the
     * strictest offer of the variant, its sub-family and its family.
     */
    public function testTheVariantsOfASubFamilyAreListedInItsStead(): void
    {
        $tee = $this->product('X-TEE', ['tees'], 'T-shirt');
        $tee->defineAxes(['colour', 'size'], ['colour']);

        $products = [$tee];

        foreach (['black', 'white', 'red', 'blue', 'green'] as $colour) {
            $subFamily = Product::subFamily($tee, 'X-TEE-'.strtoupper($colour), ['colour' => $colour]);
            $products[] = $subFamily;
            $products[] = Product::variant($tee, $subFamily->sku.'-M', ['colour' => $colour, 'size' => 'M'], subFamily: $subFamily);
        }

        [, , , $white, , $red, , $blue, , $green] = $products;
        $white->changeOffer(Offer::of(Visibility::Listed, false));
        $red->withdraw();
        $blue->changeOffer(Offer::of(Visibility::Unlisted));
        $green->sellThrough(['other']);

        foreach ($products as $product) {
            $this->entityManager->persist($product);
        }

        $this->entityManager->flush();
        // As MySQL keeps them, the shorter key first: the list gives them back in the order of the family's axes.
        $this->store('X-TEE-BLACK-M', 'options', '{"size":"M","colour":"black"}');
        $page = $this->listing->page('tees', limit: 50);
        $listed = array_values(array_filter($page->products, static fn (ListedProduct $product): bool => str_starts_with($product->sku, 'X-')));

        self::assertSame(['X-TEE', 'X-TEE-BLACK-M', 'X-TEE-WHITE-M'], array_map(static fn (ListedProduct $product): string => $product->sku, $listed));
        self::assertEquals([Offer::full(), Offer::full(), Offer::of(Visibility::Listed, false)], array_map(static fn (ListedProduct $product): Offer => $product->offer, $listed));
        self::assertSame(['colour' => 'black', 'size' => 'M'], $listed[1]->options);
        self::assertSame('T-shirt — black / M', $listed[1]->name);
    }

    public function testAListedProductCarriesWhatAPageShows(): void
    {
        [$dice, $shirt, $medium] = $this->listing->page(null, limit: 3)->products;

        self::assertSame(['A-DICE', ProductKind::Physical, 'Dice', 1_000, 'CAD', 'goods'], [$dice->sku, $dice->kind, $dice->name, $dice->price->minorUnits, $dice->price->currency->code, $dice->taxCategory]);
        self::assertSame(['brand' => 'Gnome', 'gtin' => '4006381333931'], $dice->attributes);
        self::assertNull($dice->family);
        self::assertSame([], $dice->options);
        self::assertFalse($dice->isFamily());
        self::assertSame(['size'], $shirt->axes);
        self::assertTrue($shirt->isFamily());
        self::assertSame('SHIRT', $medium->family);
        self::assertSame(['size' => 'M'], $medium->options);
        self::assertSame(ProductKind::Digital, $this->listing->page('web', 'B', 1)->products[0]->kind);
    }

    public function testAListedProductCarriesWhatAStruckPriceReads(): void
    {
        $dice = $this->entityManager->find(Product::class, 'A-DICE');
        self::assertInstanceOf(Product::class, $dice);
        $dice->reprice(Money::of(1_000, Currency::of('CAD')), new DateTimeImmutable('2025-01-01T00:00:00+00:00'));
        $dice->reprice(Money::of(800, Currency::of('CAD')), new DateTimeImmutable('2025-09-01T12:30:00-04:00'));

        $this->entityManager->flush();

        [$listed, $shirt] = $this->listing->page(null, limit: 2)->products;
        $at = new DateTimeImmutable('2025-09-02T00:00:00+00:00');

        self::assertEquals(new DateTimeImmutable('2025-09-01T16:30:00+00:00'), $listed->pricedSince);
        self::assertEquals(ReferencePrice::of(Money::of(1_000, Currency::of('CAD')), new DateTimeImmutable('2025-01-01T00:00:00+00:00'), new DateTimeImmutable('2025-09-01T16:30:00+00:00')), $listed->referencePrice);
        self::assertEquals(new StruckPrices()->of($dice, Money::of(800, Currency::of('CAD')), $at), new StruckPrices()->of($listed, Money::of(800, Currency::of('CAD')), $at));
        self::assertNull($shirt->pricedSince);
        self::assertNull($shirt->referencePrice);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function partialReferences(): iterable
    {
        yield 'the price alone' => ['reference_price = 1200'];
        yield 'the moments alone' => ["reference_charged_from = '2025-01-01 00:00:00', reference_charged_until = '2025-09-01 00:00:00'"];
        yield 'the price from a moment' => ["reference_price = 1200, reference_charged_from = '2025-01-01 00:00:00'"];
        yield 'the price until a moment' => ["reference_price = 1200, reference_charged_until = '2025-09-01 00:00:00'"];
    }

    #[DataProvider('partialReferences')]
    public function testARowMissingPartOfItsReferenceListsNone(string $assignments): void
    {
        $this->entityManager->getConnection()->executeStatement('UPDATE '.DbalProductListing::TABLE.' SET '.$assignments.' WHERE sku = :sku', ['sku' => 'A-DICE']);

        self::assertNull($this->listing->page(null, limit: 1)->products[0]->referencePrice);
    }

    /**
     * SQLite keeps what a row written by hand puts in an integer column: a price that is no integer is read as its
     * integer part, and one that is no number as zero. The other databases refuse such a row.
     */
    public function testAPriceThatIsNoIntegerIsReadAsOne(): void
    {
        if (!str_starts_with((string) $this->url(), 'sqlite')) {
            self::markTestSkipped('Only SQLite keeps a price that is no integer.');
        }

        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('UPDATE '.DbalProductListing::TABLE." SET price = 999.9 WHERE sku = 'A-DICE'");
        $connection->executeStatement('UPDATE '.DbalProductListing::TABLE." SET price = 'free' WHERE sku = 'SHIRT'");

        self::assertSame([999, 0], array_map(static fn (ListedProduct $product): int => $product->price->minorUnits, $this->listing->page(null, limit: 2)->products));
    }

    public function testTheCursorReadsOnAcrossPagesAndBatches(): void
    {
        $first = $this->listing->page('store', limit: 2);
        self::assertSame(['A-DICE', 'D-STORE'], $this->skus($first));
        self::assertSame('D-STORE', $first->next);

        $second = $this->listing->page('store', $first->next, 2);
        self::assertSame(['SHIRT', 'SHIRT-M'], $this->skus($second));
        self::assertSame('SHIRT-M', $second->next);

        $third = $this->listing->page('store', $second->next, 2);
        self::assertSame(['SHIRT-S'], $this->skus($third));
        self::assertNull($third->next);
    }

    public function testThePagesReadBackwardsToo(): void
    {
        $first = $this->listing->page('store', limit: 3, direction: SortDirection::Descending);
        self::assertSame(['SHIRT-S', 'SHIRT-M', 'SHIRT'], $this->skus($first));
        self::assertSame('SHIRT', $first->next);

        $second = $this->listing->page('store', $first->next, 3, direction: SortDirection::Descending);
        self::assertSame(['D-STORE', 'A-DICE'], $this->skus($second));
        self::assertNull($second->next);
    }

    public function testAPageReadsTenBatchesAtMost(): void
    {
        for ($i = 1; $i <= 11; ++$i) {
            $this->entityManager->persist($this->product(\sprintf('P%02d', $i), ['store']));
        }

        $this->entityManager->flush();

        $empty = $this->listing->page('web', 'O', 1);
        self::assertSame([], $empty->products);
        self::assertSame('P10', $empty->next);

        $next = $this->listing->page('web', $empty->next, 1);
        self::assertSame(['SHIRT'], $this->skus($next));
        self::assertSame('SHIRT', $next->next);
    }

    public function testNamesAreReadAlongTheLocalesChain(): void
    {
        self::assertSame(['Dés', 'Shown in English', 'T-shirt', 'T-shirt — M', 'T-shirt — S'], $this->names($this->listing->page('web', limit: 20, locale: 'fr')));
        self::assertSame(['Dice', 'Shown in English', 'T-shirt', 'T-shirt — M', 'T-shirt — S'], $this->names($this->listing->page('web', limit: 20, locale: 'en')));

        foreach ([null, 'de', 'not a locale'] as $locale) {
            self::assertSame(['Dice', 'Shown', 'T-shirt', 'T-shirt — M', 'T-shirt — S'], $this->names($this->listing->page('web', limit: 20, locale: $locale)));
        }

        self::assertSame([], $this->listing->page('web', 'Z', 5, 'fr')->products);
    }

    public function testAPageHoldsOneToFiveHundredProducts(): void
    {
        self::assertCount(5, $this->listing->page('web', limit: 500)->products);
        self::assertCount(1, $this->listing->page('web', limit: 1)->products);

        foreach ([0, 501] as $limit) {
            try {
                $this->listing->page('web', limit: $limit);
                self::fail('The page was read.');
            } catch (InvalidArgumentException $invalidArgumentException) {
                self::assertSame(\sprintf('A page lists 1 to 500 products, not %d.', $limit), $invalidArgumentException->getMessage());
            }
        }
    }

    public function testAFullPageOfTheBatchSizeReadsOnFromTheLastRowRead(): void
    {
        $page = $this->listing->page('store', limit: 5);

        self::assertCount(5, $page->products);
        self::assertSame('W-MUG-M', $page->next);
    }

    public function testAPageHoldsFiftyProductsByDefault(): void
    {
        for ($i = 1; $i <= 52; ++$i) {
            $this->entityManager->persist($this->product(\sprintf('P%02d', $i), ['bulk']));
        }

        $this->entityManager->flush();

        $page = $this->listing->page('bulk');

        self::assertCount(50, $page->products);
        self::assertSame('P49', $page->next);
    }

    public function testNamesAreNotReadWithoutAProductOrAChain(): void
    {
        self::assertSame([], $this->listing->page('web', 'Z', 5, 'fr')->products);
        self::assertSame(0, $this->queries->touching(DbalProductListing::TRANSLATIONS));

        $this->listing->page('web', limit: 5);
        self::assertSame(0, $this->queries->touching(DbalProductListing::TRANSLATIONS));

        $this->listing->page('web', limit: 5, locale: 'de');
        self::assertSame(0, $this->queries->touching(DbalProductListing::TRANSLATIONS));

        $this->listing->page('web', limit: 5, locale: 'fr');
        self::assertSame(1, $this->queries->touching(DbalProductListing::TRANSLATIONS));
    }

    public function testTheAttributesAreListedByName(): void
    {
        $this->store('C-SHOWN', 'attributes', '{"gtin":"4006381333931","brand":"Gnome","color":"Red"}');

        self::assertSame(['brand' => 'Gnome', 'color' => 'Red', 'gtin' => '4006381333931'], $this->listing->page('web', 'B', 1)->products[0]->attributes);
    }

    public function testAColumnHoldsScalarsOnly(): void
    {
        $this->store('C-SHOWN', 'axes', '["size",null,["x"],3,true]');
        $this->store('C-SHOWN', 'options', '{"size":"M","gauge":3,"fine":true,"nested":{"x":1},"none":null}');

        $product = $this->listing->page('web', 'B', 1)->products[0];

        self::assertSame(['size', '3', '1'], $product->axes);
        // MySQL gives the keys of a JSON object in an order of its own.
        self::assertEqualsCanonicalizing(['size' => 'M', 'gauge' => '3', 'fine' => '1'], $product->options);
    }

    public function testAColumnMayNestThreeLevels(): void
    {
        $this->store('C-SHOWN', 'axes', '[[[1]]]');
        $this->store('C-SHOWN', 'options', '{"a":{"b":{"c":1}}}');

        $product = $this->listing->page('web', 'B', 1)->products[0];

        self::assertSame([], $product->axes);
        self::assertSame([], $product->options);
    }

    #[DataProvider('tooDeepColumns')]
    public function testAColumnNestingFourLevelsIsRefused(string $column, string $json): void
    {
        $this->store('C-SHOWN', $column, $json);

        $this->expectException(JsonException::class);

        $this->listing->page('web', 'B', 1);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tooDeepColumns(): iterable
    {
        yield 'axes' => ['axes', '[[[[1]]]]'];
        yield 'options' => ['options', '{"a":{"b":{"c":{"d":1}}}}'];
    }

    public function testAReservedProductIsListedToItsAudienceOnly(): void
    {
        $dice = $this->entityManager->find(Product::class, 'A-DICE');
        $shirt = $this->entityManager->find(Product::class, 'SHIRT');
        self::assertInstanceOf(Product::class, $dice);
        self::assertInstanceOf(Product::class, $shirt);
        $dice->reserveFor(Audience::of(['club'], ['c-1']));
        $shirt->reserveFor(Audience::of(['press'], announced: true));
        $this->entityManager->flush();
        $notOrderable = Offer::of(Visibility::Listed, false);

        $guest = $this->listing->page(null, limit: 20);
        self::assertSame(['SHIRT', 'SHIRT-M', 'SHIRT-S'], $this->skus($guest));
        self::assertEquals([$notOrderable, $notOrderable, $notOrderable], $this->offers($guest));
        self::assertSame([true, true, true], array_map(static fn (ListedProduct $product): bool => $product->reserved, $guest->products));
        self::assertEquals($guest, $this->listing->pageFor(Shopper::guest(), null, limit: 20));

        $member = $this->listing->pageFor(Shopper::of('c-1', ['press']), null, limit: 20);
        self::assertSame(['A-DICE', 'SHIRT', 'SHIRT-M', 'SHIRT-S'], $this->skus($member));
        self::assertEquals([Offer::full(), $notOrderable, $notOrderable, $notOrderable], $this->offers($member));
        self::assertTrue($member->products[0]->reserved);

        $shirt->reserveFor(Audience::of(['press']));
        $this->entityManager->flush();
        self::assertSame([], $this->skus($this->listing->page(null, limit: 20)));
        self::assertSame(['SHIRT-M', 'SHIRT-S'], $this->skus($this->listing->pageFor(Shopper::of(null, ['press']), null, limit: 20, families: false)));

        self::assertSame(['A-DICE'], $this->skus($this->listing->pageFor(Shopper::of(null, ['club']), 'web', limit: 1)));
        self::assertFalse($this->listing->page('web', 'B', 1)->products[0]->reserved);
    }

    public function testAReservedSubFamilyReservesItsVariants(): void
    {
        $tee = $this->product('X-TEE', [], 'T-shirt');
        $tee->defineAxes(['colour', 'size'], ['colour']);

        $black = Product::subFamily($tee, 'X-TEE-BLACK', ['colour' => 'black']);
        $medium = Product::variant($tee, 'X-TEE-BLACK-M', ['colour' => 'black', 'size' => 'M'], subFamily: $black);
        $black->reserveFor(Audience::of(['club']));

        foreach ([$tee, $black, $medium] as $product) {
            $this->entityManager->persist($product);
        }

        $this->entityManager->flush();

        self::assertSame(['X-TEE'], $this->skus($this->listing->page(null, 'SHIRT-S', 20)));

        $member = $this->listing->pageFor(Shopper::of(null, ['club']), null, 'SHIRT-S', 20);
        self::assertSame(['X-TEE', 'X-TEE-BLACK-M'], $this->skus($member));
        self::assertSame([false, true], array_map(static fn (ListedProduct $product): bool => $product->reserved, $member->products));

        $black->reserveFor(Audience::of(['club'], announced: true));
        $this->entityManager->flush();
        self::assertEquals([Offer::full(), Offer::of(Visibility::Listed, false)], $this->offers($this->listing->page(null, 'SHIRT-S', 20)));

        // The table holds an audience this version no longer reads.
        $this->store('X-TEE-BLACK', 'audience', '{"groups":"club"}');
        self::assertSame(['X-TEE'], $this->skus($this->listing->pageFor(Shopper::of(null, ['club']), null, 'SHIRT-S', 20)));
    }

    /**
     * MySQL keeps the keys of a JSON object by length, then by bytes, not in the order they were written.
     */
    public function testAStoredSubFamilyTakesAVariant(): void
    {
        $tee = $this->product('X-TEE', [], 'T-shirt');
        $tee->defineAxes(['material', 'colour', 'size'], ['material', 'colour']);

        $this->entityManager->persist($tee);
        $this->entityManager->persist(Product::subFamily($tee, 'X-TEE-WOOL', ['material' => 'wool', 'colour' => 'red']));
        $this->entityManager->flush();
        $this->entityManager->clear();

        $stored = $this->entityManager->find(Product::class, 'X-TEE');
        $wool = $this->entityManager->find(Product::class, 'X-TEE-WOOL');
        self::assertNotNull($stored);

        self::assertSame('X-TEE-WOOL', Product::variant($stored, 'X-TEE-WOOL-M', ['material' => 'wool', 'colour' => 'red', 'size' => 'M'], subFamily: $wool)->parentSku());
    }

    public function testAReservedProductWhoseAudienceIsUnreadableIsListedToNobody(): void
    {
        $this->store('A-DICE', 'audience', '{"groups":"club"}');
        $this->store('SHIRT', 'audience', '{"groups":[],"customers":[],"announced":true}');

        self::assertSame([], $this->skus($this->listing->pageFor(Shopper::of('c-1', ['club']), null, limit: 20)));
    }

    public function testAShoppersPageHoldsFiftyProductsUnlessToldOtherwise(): void
    {
        for ($n = 10; $n < 61; ++$n) {
            $this->entityManager->persist($this->product('BULK-'.$n));
        }

        $this->entityManager->flush();

        self::assertCount(50, $this->listing->pageFor(Shopper::guest(), null, families: false)->products);
    }

    public function testAnAudienceThatIsNoLongerJsonListsTheProductToNobody(): void
    {
        if (!$this->entityManager->getConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            self::markTestSkipped('Only SQLite keeps as JSON a text that does not parse.');
        }

        $this->store('A-DICE', 'audience', '{');

        self::assertNotContains('A-DICE', $this->skus($this->listing->pageFor(Shopper::of('c-1', ['club']), null, limit: 20)));
    }

    public function testAnAudienceStoredAsNullOpensTheSale(): void
    {
        $this->store('A-DICE', 'audience', 'null');

        self::assertSame(['A-DICE'], $this->skus($this->listing->page(null, limit: 1)));
        self::assertFalse($this->listing->page(null, limit: 1)->products[0]->reserved);
    }

    private function store(string $sku, string $column, string $json): void
    {
        $this->entityManager->getConnection()->executeStatement('UPDATE '.DbalProductListing::TABLE.' SET '.$column.' = :json WHERE sku = :sku', ['json' => $json, 'sku' => $sku]);
    }

    private function catalogue(): void
    {
        $dice = $this->product('A-DICE');
        $dice->describe('brand', 'Gnome');
        $dice->describe('gtin', '4006381333931');

        $hidden = $this->product('B-HIDDEN');
        $hidden->changeOffer(Offer::hidden());

        $shown = Product::create('C-SHOWN', ProductKind::Digital, 'Shown', Money::of(500, Currency::of('CAD')), 'books');
        $shown->sellThrough(['web']);
        $shown->changeOffer(Offer::of(Visibility::Listed, false));

        $withdrawn = $this->product('E-WITHDRAWN');
        $withdrawn->withdraw();

        $announced = $this->product('W-ANNOUNCED', ['fair']);
        $announced->changeOffer(Offer::of(Visibility::Listed, false, false));

        $unlisted = $this->product('W-UNLISTED', ['fair']);
        $unlisted->changeOffer(Offer::of(Visibility::Unlisted));

        $hat = $this->product('W-HAT', ['fair']);
        $hat->defineAxes(['size']);
        $hat->changeOffer(Offer::of(Visibility::Unlisted));

        $hatMedium = Product::variant($hat, 'W-HAT-M', ['size' => 'M']);
        $hatMedium->changeOffer(Offer::full());

        $mug = $this->product('W-MUG', ['fair']);
        $mug->defineAxes(['size']);
        $mug->changeOffer(Offer::of(Visibility::Listed, false, false));

        $mugMedium = Product::variant($mug, 'W-MUG-M', ['size' => 'M']);
        $mugMedium->changeOffer(Offer::full());

        $shirt = $this->product('SHIRT', [], 'T-shirt');
        $shirt->defineAxes(['size']);

        $medium = Product::variant($shirt, 'SHIRT-M', ['size' => 'M']);
        $small = Product::variant($shirt, 'SHIRT-S', ['size' => 'S']);

        $shirt->changeOffer(Offer::of(Visibility::Listed, false));
        $gone = $this->product('GONE');
        $gone->defineAxes(['size']);

        $orphan = Product::variant($gone, 'Z-ORPHAN', ['size' => 'M']);

        foreach ([$dice, $hidden, $shown, $this->product('D-STORE', ['store']), $withdrawn, $announced, $unlisted, $hat, $hatMedium, $mug, $mugMedium, $shirt, $medium, $small, $orphan] as $product) {
            $this->entityManager->persist($product);
        }

        $this->translate($dice, 'fr', 'Dés');
        $this->translate($shown, 'en', 'Shown in English');
        $this->entityManager->persist(new ProductTranslation($small, Locale::fromString('fr')));
        $this->entityManager->flush();
    }

    /**
     * @param list<string> $channels
     */
    private function product(string $sku, array $channels = [], string $name = 'Dice'): Product
    {
        $product = Product::create($sku, ProductKind::Physical, $name, Money::of(1_000, Currency::of('CAD')), 'goods');
        $product->sellThrough($channels);

        return $product;
    }

    private function translate(Product $product, string $locale, string $name): void
    {
        $translation = new ProductTranslation($product, Locale::fromString($locale));
        $translation->rename($name);

        $this->entityManager->persist($translation);
    }

    /**
     * @return list<string>
     */
    private function skus(ProductPage $page): array
    {
        return array_map(static fn (ListedProduct $product): string => $product->sku, $page->products);
    }

    /**
     * @return list<Offer>
     */
    private function offers(ProductPage $page): array
    {
        return array_map(static fn (ListedProduct $product): Offer => $product->offer, $page->products);
    }

    /**
     * @return list<string>
     */
    private function names(ProductPage $page): array
    {
        return array_map(static fn (ListedProduct $product): string => $product->name, $page->products);
    }
}
