<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Application\PriceBookPrices;
use Phil\CommerceCatalogBundle\Application\PriceRulePreview;
use Phil\CommerceCatalogBundle\Application\Rules\RuledChoices;
use Phil\CommerceCatalogBundle\Application\Rules\SaleConditions;
use Phil\CommerceCatalogBundle\Application\Rules\SaleFacts;
use Phil\CommerceCatalogBundle\Domain\Model\PriceBook;
use Phil\CommerceCatalogBundle\Domain\ValueObject\PriceTier;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;
use Phil\CommerceCatalogBundle\Tests\Unit\Support\InMemoryPriceBooks;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Rules\Exception\InvalidRule;
use Phil\Rules\Exception\LimitExceeded;
use Phil\Rules\Limits;
use Phil\Rules\Type\ConditionTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SaleFacts::class)]
#[CoversClass(SaleConditions::class)]
#[CoversClass(RuledChoices::class)]
#[CoversClass(PriceBookPrices::class)]
#[CoversClass(PriceRulePreview::class)]
#[CoversClass(PriceBook::class)]
final class SaleRulesTest extends TestCase
{
    private const string WHOLESALE = '{"version": 1, "condition": {"type": "fact.equals", "operands": {"fact": "customer_group", "value": "wholesale"}}}';

    private const string BULK = '{"version": 1, "condition": {"type": "fact.compare", "operands": {"fact": "quantity", "operator": "gte", "value": 10}}}';

    private const string CANADA_OVER_50 = '{"version": 1, "condition": {"all": [
        {"type": "fact.equals", "operands": {"fact": "country", "value": "CA"}},
        {"type": "fact.equals", "operands": {"fact": "currency", "value": "CAD"}},
        {"type": "fact.compare", "operands": {"fact": "subtotal", "operator": "gte", "value": 5000}}
    ]}}';

    public function testTheFactsOfASaleLeaveOutWhatItDoesNotKnow(): void
    {
        $at = new DateTimeImmutable('2026-12-15 10:00:00');
        $guest = SaleFacts::of($at);

        self::assertSame($at, $guest->get(SaleFacts::MOMENT));
        foreach ([SaleFacts::CUSTOMER_GROUP, SaleFacts::CHANNEL, SaleFacts::CUSTOMER, SaleFacts::GROUPS, SaleFacts::QUANTITY, SaleFacts::SUBTOTAL, SaleFacts::CURRENCY, SaleFacts::COUNTRY] as $unknown) {
            self::assertFalse($guest->has($unknown), $unknown);
        }

        $sale = SaleFacts::of($at, 'wholesale', 'web', Shopper::of('c-1', ['club']), 3, $this->cad(4_200), 'ca', ['loyalty' => 7, SaleFacts::CHANNEL => 'forged']);

        self::assertSame('wholesale', $sale->get(SaleFacts::CUSTOMER_GROUP));
        self::assertSame('web', $sale->get(SaleFacts::CHANNEL));
        self::assertSame('c-1', $sale->get(SaleFacts::CUSTOMER));
        self::assertSame(['club'], $sale->get(SaleFacts::GROUPS));
        self::assertSame(3, $sale->get(SaleFacts::QUANTITY));
        self::assertSame(4_200, $sale->get(SaleFacts::SUBTOTAL));
        self::assertSame('CAD', $sale->get(SaleFacts::CURRENCY));
        self::assertSame('CA', $sale->get(SaleFacts::COUNTRY));
        self::assertSame(7, $sale->get('loyalty'));

        $line = SaleFacts::ofPricing(PricingContext::of(2, $at, 'retail', 'pos'), Shopper::of(null, ['club']));
        self::assertSame(2, $line->get(SaleFacts::QUANTITY));
        self::assertSame('retail', $line->get(SaleFacts::CUSTOMER_GROUP));
        self::assertSame('pos', $line->get(SaleFacts::CHANNEL));
        self::assertSame(['club'], $line->get(SaleFacts::GROUPS));
        self::assertFalse($line->has(SaleFacts::CUSTOMER));
    }

    public function testAConditionIsReadOnceAndWrittenCanonically(): void
    {
        $conditions = new SaleConditions();
        $rule = $conditions->read(self::WHOLESALE);

        self::assertSame($rule, $conditions->read(self::WHOLESALE));
        self::assertSame($conditions->write($rule), $conditions->canonical(self::WHOLESALE));
        self::assertStringNotContainsString(' ', $conditions->canonical(self::WHOLESALE));

        $conditions->reset();
        self::assertNotSame($rule, $conditions->read(self::WHOLESALE));

        $this->expectException(InvalidRule::class);
        $conditions->canonical('{"version": 1, "condition": {"type": "eval", "operands": {}}}');
    }

    public function testTheReadCacheStartsOverPastItsBound(): void
    {
        $conditions = new SaleConditions();
        $first = $conditions->read($this->quantityAtLeast(0));
        for ($quantity = 1; $quantity < SaleConditions::MAX_READ; ++$quantity) {
            $conditions->read($this->quantityAtLeast($quantity));
        }

        self::assertSame($first, $conditions->read($this->quantityAtLeast(0)));
        $conditions->read($this->quantityAtLeast(SaleConditions::MAX_READ));
        self::assertNotSame($first, $conditions->read($this->quantityAtLeast(0)));
    }

    public function testOnlyTheTypesGivenAreAllowed(): void
    {
        $this->expectException(InvalidRule::class);
        new SaleConditions(new ConditionTypes())->read(self::WHOLESALE);
    }

    public function testTheLimitsGivenBoundTheConditions(): void
    {
        $this->expectException(LimitExceeded::class);
        new SaleConditions(limits: new Limits(maxBytes: 16))->read(self::WHOLESALE);
    }

    public function testAPaymentOrDeliveryMethodIsOfferedWhenItsConditionPasses(): void
    {
        $choices = new RuledChoices(new SaleConditions(), ['invoice' => self::WHOLESALE, 'free_shipping' => self::CANADA_OVER_50]);
        $at = new DateTimeImmutable('2026-12-15');
        $retail = SaleFacts::of($at, 'retail', subtotal: $this->cad(6_000), country: 'ca');
        $wholesale = SaleFacts::of($at, 'wholesale', subtotal: $this->cad(4_999), country: 'CA');

        self::assertSame(['card', 'free_shipping'], $choices->eligible(['card', 'invoice', 'free_shipping'], $retail));
        self::assertSame(['invoice', 'card'], $choices->eligible(['invoice', 'card', 'free_shipping'], $wholesale));
        self::assertTrue($choices->allows('card', $retail));
        self::assertNull($choices->why('card', $retail));

        $why = $choices->why('free_shipping', $wholesale);
        self::assertNotNull($why);
        self::assertFalse($why->passed);
        self::assertFalse($choices->allows('free_shipping', SaleFacts::of($at, subtotal: Money::of(9_000, Currency::of('USD')), country: 'CA')));
    }

    public function testAMisspeltConditionThrowsWhenTheChoicesAreBuilt(): void
    {
        $this->expectException(InvalidRule::class);
        new RuledChoices(new SaleConditions(), ['invoice' => '{"version": 1, "condition": {"type": "fact.equal", "operands": {}}}']);
    }

    public function testAMethodHasACode(): void
    {
        $this->expectException(InvalidValue::class);
        new RuledChoices(new SaleConditions(), ['' => self::WHOLESALE]);
    }

    public function testAPriceBookAppliesOnlyWhenItsRulePasses(): void
    {
        $conditions = new SaleConditions();
        $bulk = $this->book('bulk', 800);
        $bulk->restrictTo($conditions->canonical(self::BULK));

        $prices = new PriceBookPrices(new InMemoryPriceBooks($bulk), $conditions);
        $at = new DateTimeImmutable('2026-12-15');

        self::assertSame($conditions->canonical(self::BULK), $bulk->rule());
        self::assertNull($prices->priceFor($this->dice(), PricingContext::of(9, $at)));
        self::assertSame(800, $prices->priceFor($this->dice(), PricingContext::of(10, $at))?->minorUnits);

        $bulk->restrictTo(null);
        self::assertNull($bulk->rule());
        self::assertSame(800, $prices->priceFor($this->dice(), PricingContext::of(1, $at))?->minorUnits);
    }

    public function testABookFailingItsRuleLetsTheNextOnePrice(): void
    {
        $conditions = new SaleConditions();
        $wholesale = $this->book('wholesale', 700);
        $wholesale->restrictTo($conditions->canonical(self::WHOLESALE));

        $everyone = $this->book('everyone', 900, ['wholesale']);
        $prices = new PriceBookPrices(new InMemoryPriceBooks($everyone, $wholesale), $conditions);
        $at = new DateTimeImmutable('2026-12-15');

        self::assertSame(700, $prices->priceFor($this->dice(), PricingContext::of(1, $at, 'wholesale'))?->minorUnits);
        self::assertSame(900, $prices->priceFor($this->dice(), PricingContext::of(1, $at, 'retail'))?->minorUnits);

        $read = $conditions->read((string) $wholesale->rule());
        $prices->reset();
        self::assertNotSame($read, $conditions->read((string) $wholesale->rule()), 'the conditions are read again');
        self::assertSame(900, $prices->priceFor($this->dice(), PricingContext::of(1, $at))?->minorUnits);
    }

    public function testAnEmptyConditionIsRefused(): void
    {
        $this->expectException(InvalidValue::class);
        $this->book('bulk', 800)->restrictTo(' ');
    }

    public function testThePreviewShowsThePricesBeforeAndAfterAChange(): void
    {
        $conditions = new SaleConditions();
        $current = $this->book('sale', 900);
        $repository = new InMemoryPriceBooks($current);
        $prices = new PriceBookPrices($repository, $conditions);
        $preview = new PriceRulePreview($prices);
        $at = new DateTimeImmutable('2026-12-15');
        $lines = [[$this->dice(), PricingContext::of(1, $at)], [$this->dice(), PricingContext::of(12, $at)], [$this->dice('MEEPLE'), PricingContext::of(1, $at)]];

        $edited = $this->book('sale', 900);
        $edited->restrictTo($conditions->canonical(self::BULK));
        $edited->setPrice(PriceTier::of('DICE', 10, $this->cad(750)));

        self::assertSame([
            ['DICE', 1, 900, 1_000, true],
            ['DICE', 12, 900, 750, true],
            ['MEEPLE', 1, 1_000, 1_000, false],
        ], $this->flat($preview->compare($edited, $lines)));

        $withdrawn = $this->book('sale', 900);
        $withdrawn->withdraw();
        self::assertSame([['DICE', 1, 900, 1_000, true]], $this->flat($preview->compare($withdrawn, [$lines[0]])));

        self::assertSame([['DICE', 1, 900, 900, false]], $this->flat($preview->compare($this->book('more', 600, ['sale'], 'MEEPLE'), [[$this->dice(), PricingContext::of(1, $at)]])), 'a new book whose prices lose to the current one changes nothing it does not price');
        self::assertSame($current, $repository->find('sale'), 'nothing is written');
        self::assertSame(900, $prices->priceFor($this->dice(), PricingContext::of(1, $at))?->minorUnits);
    }

    public function testAPreviewIsBounded(): void
    {
        $line = [$this->dice(), PricingContext::of(1, new DateTimeImmutable('2026-12-15'))];
        $preview = new PriceRulePreview(new PriceBookPrices(new InMemoryPriceBooks()));

        self::assertCount(PriceRulePreview::MAX_LINES, $preview->compare($this->book('sale', 900), array_fill(0, PriceRulePreview::MAX_LINES, $line)));

        $this->expectException(InvalidValue::class);
        $preview->compare($this->book('sale', 900), array_fill(0, PriceRulePreview::MAX_LINES + 1, $line));
    }

    /**
     * @param list<array{sku: string, quantity: int, before: Money, after: Money, changed: bool}> $rows
     *
     * @return list<array{string, int, int, int, bool}>
     */
    private function flat(array $rows): array
    {
        return array_map(static fn (array $row): array => [$row['sku'], $row['quantity'], $row['before']->minorUnits, $row['after']->minorUnits, $row['changed']], $rows);
    }

    /**
     * @param list<string> $after
     */
    private function book(string $code, int $price, array $after = [], string $sku = 'DICE'): PriceBook
    {
        $book = PriceBook::create($code, ucfirst($code), Currency::of('CAD'), after: $after);
        $book->setPrice(PriceTier::of($sku, 1, $this->cad($price)));

        return $book;
    }

    private function dice(string $sku = 'DICE'): Sellable
    {
        return Sellable::of(SellableReference::of('product', $sku), 'Dice', $this->cad(1_000), 'goods');
    }

    private function quantityAtLeast(int $quantity): string
    {
        return \sprintf('{"version": 1, "condition": {"type": "fact.compare", "operands": {"fact": "quantity", "operator": "gte", "value": %d}}}', $quantity);
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
