<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceCatalogBundle\Domain\Exception\CatalogRefused;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\AxisValues;
use Phil\CommerceCatalogBundle\Domain\Product\InheritedField;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ProductComponent;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ReferencePrice;
use Phil\Ddd\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

/**
 * Families on two levels, inheritance field by field, options apart from properties, and product types.
 */
#[CoversClass(Product::class)]
#[CoversClass(AxisValues::class)]
#[CoversClass(InheritedField::class)]
#[CoversClass(CatalogRefused::class)]
final class ProductInheritanceTest extends TestCase
{
    public function testAFamilyOnTwoLevelsGivesItsFirstAxesToItsSubFamilies(): void
    {
        $shirt = $this->shirt();

        self::assertSame(['colour', 'size'], $shirt->axes());
        self::assertSame(['colour'], $shirt->firstLevelAxes());
        self::assertTrue($shirt->hasTwoLevels());
        self::assertTrue($shirt->isChosenThroughVariants());

        $black = Product::subFamily($shirt, 'SHIRT-BLACK', ['colour' => 'black']);
        self::assertTrue($black->isSubFamily());
        self::assertFalse($black->isFamily());
        self::assertTrue($black->isChosenThroughVariants());
        self::assertSame('SHIRT', $black->family());
        self::assertSame('SHIRT', $black->parentSku());
        self::assertNull($black->subFamilySku());
        self::assertSame(['colour' => 'black'], $black->options());
        self::assertSame('T-shirt — black', $black->name());
        self::assertSame(2_500, $black->price->minorUnits);

        $medium = Product::variant($shirt, 'SHIRT-BLACK-M', ['size' => 'M', 'colour' => 'black'], subFamily: $black);
        self::assertFalse($medium->isSubFamily());
        self::assertFalse($medium->isChosenThroughVariants());
        self::assertSame('SHIRT', $medium->family());
        self::assertSame('SHIRT-BLACK', $medium->parentSku());
        self::assertSame('SHIRT-BLACK', $medium->subFamilySku());
        self::assertSame(['colour' => 'black', 'size' => 'M'], $medium->options());
        self::assertSame('T-shirt — black / M', $medium->name());

        $shirt->defineAxes(['colour', 'size']);
        self::assertSame([], $shirt->firstLevelAxes());
        self::assertFalse($shirt->hasTwoLevels());
        self::assertFalse($this->plain()->isChosenThroughVariants());
        self::assertNull($this->plain()->parentSku());
    }

    public function testASubFamilyTakesWhatItIsGivenAndTheRestFromItsFamily(): void
    {
        $shirt = $this->shirt();
        $shirt->sellThrough(['web']);
        $shirt->classify('clothing');
        $shirt->trackSerialNumbers();
        $shirt->changeOffer(Offer::of(Visibility::Unlisted, false, true));

        $black = Product::subFamily($shirt, 'SHIRT-BLACK', ['colour' => 'black'], Money::of(2_800, Currency::of('CAD')), 'Black T-shirt');
        self::assertSame('Black T-shirt', $black->name());
        self::assertSame(2_800, $black->price->minorUnits);
        self::assertSame(['web'], $black->channels());
        self::assertSame('clothing', $black->taxCategory());
        self::assertTrue($black->tracksSerialNumbers());
        self::assertEquals(Offer::of(Visibility::Unlisted, false, true), $black->offer());
        self::assertSame([InheritedField::Name, InheritedField::Price], $black->ownFields());

        $medium = Product::variant($shirt, 'SHIRT-BLACK-M', ['colour' => 'black', 'size' => 'M'], subFamily: $black);
        self::assertSame('Black T-shirt / M', $medium->name());
        self::assertSame(2_800, $medium->price->minorUnits);
        self::assertSame([], $medium->ownFields());
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('invalidSubFamilies')]
    public function testASubFamilyGivesItsFirstLevelOneValueEach(array $options, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        Product::subFamily($this->shirt(), 'SHIRT-BLACK', $options);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidSubFamilies(): iterable
    {
        yield 'no value' => [[], 'A variant of SHIRT gives its axis colour a value of 1 to 64 characters, not blank.'];
        yield 'a second-level value' => [['colour' => 'black', 'size' => 'M'], 'A variant of SHIRT gives values to its axes colour only.'];
    }

    public function testAFamilyOnOneLevelHasNoSubFamilies(): void
    {
        $shirt = $this->plain();
        $shirt->defineAxes(['colour']);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The family PLAIN has one level: it has no sub-families.');

        Product::subFamily($shirt, 'PLAIN-BLACK', ['colour' => 'black']);
    }

    public function testAVariantOfAFamilyOnOneLevelBelongsToNoSubFamily(): void
    {
        $shirt = $this->shirt();
        $black = Product::subFamily($shirt, 'SHIRT-BLACK', ['colour' => 'black']);
        $shirt->defineAxes(['colour', 'size']);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The family SHIRT has one level: its variants belong to no sub-family.');

        Product::variant($shirt, 'SHIRT-BLACK-M', ['colour' => 'black', 'size' => 'M'], subFamily: $black);
    }

    public function testAVariantOnTwoLevelsBelongsToTheSubFamilyOfItsValues(): void
    {
        $shirt = $this->shirt();
        $other = $this->shirt('OTHER');
        $white = Product::subFamily($shirt, 'SHIRT-WHITE', ['colour' => 'white']);
        $foreign = Product::subFamily($other, 'OTHER-BLACK', ['colour' => 'black']);
        $variant = Product::variant($this->oneLevel(), 'ONE-M', ['size' => 'M']);

        foreach ([null, $white, $foreign, $variant] as $subFamily) {
            try {
                Product::variant($shirt, 'SHIRT-BLACK-M', ['colour' => 'black', 'size' => 'M'], subFamily: $subFamily);
                self::fail('A variant outside the sub-family of its values is refused.');
            } catch (InvalidValue $invalidValue) {
                self::assertSame('A variant of SHIRT, a family on two levels, belongs to the sub-family of its values black.', $invalidValue->getMessage());
            }
        }
    }

    public function testTheOrderAServerKeepsTheOptionsInDoesNotMatter(): void
    {
        $shirt = $this->threeAxes();
        $wool = Product::subFamily($shirt, 'SHIRT-WOOL', ['material' => 'wool', 'colour' => '1']);
        new ReflectionProperty(Product::class, 'options')->setValue($wool, ['colour' => '1', 'material' => 'wool']);

        self::assertSame('SHIRT-WOOL', Product::variant($shirt, 'SHIRT-WOOL-M', ['material' => 'wool', 'colour' => '1', 'size' => 'M'], subFamily: $wool)->parentSku());

        $this->expectException(InvalidValue::class);
        Product::variant($shirt, 'SHIRT-WOOL-L', ['material' => 'wool', 'colour' => '01', 'size' => 'L'], subFamily: $wool);
    }

    public function testASubFamilyStoredWithAnotherNumberOfOptionsIsRefused(): void
    {
        $shirt = $this->threeAxes();
        $wool = Product::subFamily($shirt, 'SHIRT-WOOL', ['material' => 'wool', 'colour' => 'red']);
        new ReflectionProperty(Product::class, 'options')->setValue($wool, ['material' => 'wool', 'colour' => 'red', 'cut' => 'slim']);

        $this->expectException(InvalidValue::class);
        Product::variant($shirt, 'SHIRT-WOOL-M', ['material' => 'wool', 'colour' => 'red', 'size' => 'M'], subFamily: $wool);
    }

    public function testAVariantNamedAfterASubFamilyIsNoSubFamily(): void
    {
        $shirt = $this->shirt();
        $black = Product::subFamily($shirt, 'SHIRT-BLACK', ['colour' => 'black']);
        $variant = Product::variant($shirt, 'SHIRT-BLACK-M', ['colour' => 'black', 'size' => 'M'], subFamily: $black);
        $impostor = Product::create('IMPOSTOR', ProductKind::Physical, 'Impostor', Money::of(1, Currency::of('CAD')), 'goods');

        foreach ([$variant, $impostor] as $notSubFamily) {
            try {
                Product::variant($shirt, 'SHIRT-BLACK-L', ['colour' => 'black', 'size' => 'L'], subFamily: $notSubFamily);
                self::fail('Only a sub-family holds variants.');
            } catch (InvalidValue $invalidValue) {
                self::assertStringContainsString('belongs to the sub-family of its values black', $invalidValue->getMessage());
            }
        }
    }

    /**
     * @param list<string> $axes
     * @param list<string> $firstLevel
     */
    #[DataProvider('invalidFirstLevels')]
    public function testTheFirstLevelTakesTheFirstAxesAndLeavesOne(array $axes, array $firstLevel): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The first level of PLAIN takes its first axes, and leaves one at least to the second level.');

        $this->plain()->defineAxes($axes, $firstLevel);
    }

    /**
     * @return iterable<string, array{list<string>, list<string>}>
     */
    public static function invalidFirstLevels(): iterable
    {
        yield 'every axis' => [['colour', 'size'], ['colour', 'size']];
        yield 'not the first' => [['colour', 'size'], ['size']];
        yield 'out of order' => [['colour', 'size', 'sleeve'], ['size', 'colour']];
        yield 'no axis' => [[], ['colour']];
        yield 'an unknown axis' => [['colour', 'size'], ['fit']];
    }

    public function testTheFirstLevelIsAListWithoutDuplicates(): void
    {
        $shirt = $this->plain();
        $shirt->defineAxes(['colour', 'sleeve', 'size'], ['colour', 'colour', 'sleeve']);

        self::assertSame(['colour', 'sleeve'], $shirt->firstLevelAxes());
    }

    public function testAVariantInheritsItsNameAndPriceUnlessGiven(): void
    {
        $shirt = $this->oneLevel();

        $inheriting = Product::variant($shirt, 'ONE-M', ['size' => 'M']);
        $named = Product::variant($shirt, 'ONE-L', ['size' => 'L'], name: 'Large');
        $priced = Product::variant($shirt, 'ONE-XL', ['size' => 'XL'], Money::of(2_900, Currency::of('CAD')));

        self::assertSame([], $inheriting->ownFields());
        self::assertSame([InheritedField::Name], $named->ownFields());
        self::assertSame([InheritedField::Price], $priced->ownFields());

        foreach (InheritedField::cases() as $field) {
            self::assertTrue($inheriting->inherits($field));
            self::assertFalse($shirt->inherits($field));
            self::assertSame(InheritedField::Name !== $field, $named->inherits($field));
        }

        self::assertSame([], $shirt->ownFields());
    }

    public function testInheritedFieldsFollowTheParentAndOwnOnesStay(): void
    {
        $shirt = $this->oneLevel();
        $medium = Product::variant($shirt, 'ONE-M', ['size' => 'M']);
        $large = Product::variant($shirt, 'ONE-L', ['size' => 'L'], Money::of(2_900, Currency::of('CAD')), 'Large T-shirt');

        self::assertFalse($medium->takeFrom($shirt));
        self::assertFalse($large->takeFrom($shirt));

        $shirt->rename('Shirt');
        $shirt->reprice(Money::of(3_000, Currency::of('CAD')));
        $shirt->classify('clothing');
        $shirt->sellThrough(['web', 'fair']);
        $shirt->trackSerialNumbers();

        self::assertTrue($medium->takeFrom($shirt));
        self::assertSame(['Shirt — M', 3_000, 'clothing', ['web', 'fair'], true], $this->fields($medium));
        self::assertTrue($large->takeFrom($shirt));
        self::assertSame(['Large T-shirt', 2_900, 'clothing', ['web', 'fair'], true], $this->fields($large));
        self::assertFalse($medium->takeFrom($shirt));
    }

    public function testAVariantOnTwoLevelsNamesOnlyTheValuesBelowItsSubFamily(): void
    {
        $shirt = $this->shirt();
        $black = Product::subFamily($shirt, 'SHIRT-BLACK', ['colour' => 'black']);
        $medium = Product::variant($shirt, 'SHIRT-BLACK-M', ['size' => 'M', 'colour' => 'black'], subFamily: $black);

        $shirt->rename('Shirt');

        self::assertTrue($black->takeFrom($shirt));
        self::assertTrue($medium->takeFrom($black));
        self::assertSame(['Shirt — black', 'Shirt — black / M'], [$black->name(), $medium->name()]);
    }

    /**
     * Each field changes alone, so that a change of one is seen without the others.
     */
    public function testEachInheritedFieldIsTakenAndReportedAlone(): void
    {
        $shirt = $this->oneLevel();
        $medium = Product::variant($shirt, 'ONE-M', ['size' => 'M']);
        $changes = [
            static fn () => $shirt->rename('Shirt'),
            static fn () => $shirt->reprice(Money::of(3_000, Currency::of('CAD'))),
            static fn () => $shirt->classify('clothing'),
            static fn () => $shirt->sellThrough(['web']),
            static fn () => $shirt->trackSerialNumbers(),
        ];

        foreach ($changes as $change) {
            $change();
            self::assertTrue($medium->takeFrom($shirt));
            self::assertFalse($medium->takeFrom($shirt));
        }

        self::assertSame(['Shirt — M', 3_000, 'clothing', ['web'], true], $this->fields($medium));
    }

    public function testAFieldKeptOwnStaysUntilInheritedAgain(): void
    {
        $shirt = $this->oneLevel();
        $medium = Product::variant($shirt, 'ONE-M', ['size' => 'M']);

        $medium->keepOwn(InheritedField::TaxCategory);
        $medium->keepOwn(InheritedField::TaxCategory);
        $medium->keepOwn(InheritedField::Channels);
        $medium->classify('children');
        $medium->sellThrough(['fair']);
        self::assertSame([InheritedField::TaxCategory, InheritedField::Channels], $medium->ownFields());
        self::assertFalse($medium->inherits(InheritedField::TaxCategory));

        $shirt->classify('clothing');
        $shirt->sellThrough(['web']);
        self::assertFalse($medium->takeFrom($shirt));
        self::assertSame(['children', ['fair']], [$medium->taxCategory(), $medium->channels()]);

        $medium->inherit(InheritedField::TaxCategory);
        self::assertSame([InheritedField::Channels], $medium->ownFields());
        self::assertTrue($medium->takeFrom($shirt));
        self::assertSame(['clothing', ['fair']], [$medium->taxCategory(), $medium->channels()]);

        $medium->inherit(InheritedField::Channels);
        $medium->inherit(InheritedField::Channels);
        self::assertSame([], $medium->ownFields());
        self::assertTrue($medium->takeFrom($shirt));
        self::assertSame(['web'], $medium->channels());
    }

    /**
     * A variant stored before inheritance went field by field has no list: it kept the name and price it was created
     * with, and took the rest from its family.
     */
    public function testAVariantStoredBeforeKeepsItsNameAndPrice(): void
    {
        $shirt = $this->oneLevel();
        $medium = Product::variant($shirt, 'ONE-M', ['size' => 'M']);
        new ReflectionProperty(Product::class, 'ownFields')->setValue($medium, null);

        self::assertSame([InheritedField::Name, InheritedField::Price], $medium->ownFields());
        $shirt->rename('Shirt');
        $shirt->classify('clothing');
        self::assertTrue($medium->takeFrom($shirt));
        self::assertSame(['T-shirt — M', 'clothing'], [$medium->name(), $medium->taxCategory()]);
    }

    public function testTheOwnFieldsKeepTheOrderOfTheFields(): void
    {
        $medium = Product::variant($this->oneLevel(), 'ONE-M', ['size' => 'M']);
        $medium->keepOwn(InheritedField::SerialNumbers);
        $medium->keepOwn(InheritedField::Name);
        $medium->keepOwn(InheritedField::Channels);

        self::assertSame([InheritedField::Name, InheritedField::Channels, InheritedField::SerialNumbers], $medium->ownFields());
    }

    public function testAProductOfItsOwnInheritsNothing(): void
    {
        $plain = $this->plain();

        foreach ([static fn () => $plain->keepOwn(InheritedField::Name), static fn () => $plain->inherit(InheritedField::Price)] as $change) {
            try {
                $change();
                self::fail('A product of its own keeps every field.');
            } catch (InvalidValue $invalidValue) {
                self::assertSame('The product PLAIN is neither a variant nor a sub-family: it inherits nothing.', $invalidValue->getMessage());
            }
        }
    }

    public function testAProductInheritsFromItsParentOnly(): void
    {
        $shirt = $this->shirt();
        $black = Product::subFamily($shirt, 'SHIRT-BLACK', ['colour' => 'black']);
        $medium = Product::variant($shirt, 'SHIRT-BLACK-M', ['colour' => 'black', 'size' => 'M'], subFamily: $black);

        try {
            $medium->takeFrom($shirt);
            self::fail('A variant of a sub-family inherits from it.');
        } catch (InvalidValue $invalidValue) {
            self::assertSame('The product SHIRT-BLACK-M inherits from SHIRT-BLACK, not from SHIRT.', $invalidValue->getMessage());
        }

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The product PLAIN inherits from no product, not from SHIRT.');

        $this->plain()->takeFrom($shirt);
    }

    public function testAnInheritedPriceComesWithItsMomentAndReference(): void
    {
        $since = new DateTimeImmutable('2026-01-01 00:00:00 UTC');
        $cut = new DateTimeImmutable('2026-09-01 00:00:00 UTC');
        $shirt = Product::create('ONE', ProductKind::Physical, 'T-shirt', Money::of(3_000, Currency::of('CAD')), 'goods', $since);
        $shirt->defineAxes(['size']);

        $medium = Product::variant($shirt, 'ONE-M', ['size' => 'M']);
        self::assertEquals($since, $medium->pricedSince());

        $shirt->reprice(Money::of(2_500, Currency::of('CAD')), $cut);
        self::assertTrue($medium->takeFrom($shirt));
        self::assertSame(2_500, $medium->price->minorUnits);
        self::assertEquals($cut, $medium->pricedSince());
        self::assertEquals(ReferencePrice::of(Money::of(3_000, Currency::of('CAD')), $since, $cut), $medium->referencePrice());

        $recorded = ReferencePrice::of(Money::of(3_200, Currency::of('CAD')), $since, new DateTimeImmutable('2026-08-01 00:00:00 UTC'));
        $shirt->recordReferencePrice($recorded);
        self::assertTrue($medium->takeFrom($shirt));
        self::assertEquals($recorded, $medium->referencePrice());

        $shirt->recordReferencePrice(ReferencePrice::of(Money::of(3_200, Currency::of('CAD')), new DateTimeImmutable('2026-02-01 00:00:00 UTC'), $recorded->chargedUntil));
        self::assertTrue($medium->takeFrom($shirt));
        $shirt->recordReferencePrice(ReferencePrice::of(Money::of(3_200, Currency::of('CAD')), new DateTimeImmutable('2026-02-01 00:00:00 UTC'), new DateTimeImmutable('2026-08-02 00:00:00 UTC')));
        self::assertTrue($medium->takeFrom($shirt));
        $shirt->recordReferencePrice(null);
        self::assertTrue($medium->takeFrom($shirt));
        self::assertNull($medium->referencePrice());
    }

    public function testAnEqualMomentIsNoChange(): void
    {
        $shirt = Product::create('ONE', ProductKind::Physical, 'T-shirt', Money::of(3_000, Currency::of('CAD')), 'goods', new DateTimeImmutable('2026-01-01 00:00:00 UTC'));
        $shirt->defineAxes(['size']);

        $medium = Product::variant($shirt, 'ONE-M', ['size' => 'M']);

        $other = Product::create('ONE', ProductKind::Physical, 'T-shirt', Money::of(3_000, Currency::of('CAD')), 'goods', new DateTimeImmutable('2026-01-01 00:00:00 UTC'));
        $other->defineAxes(['size']);

        self::assertFalse($medium->takeFrom($other));
    }

    public function testAPriceInAnotherCurrencyIsNotInherited(): void
    {
        $shirt = $this->oneLevel();
        $medium = Product::variant($shirt, 'ONE-M', ['size' => 'M'], Money::of(2_000, Currency::of('USD')));
        $medium->inherit(InheritedField::Price);

        $this->expectException(CatalogRefused::class);
        $this->expectExceptionMessageIsOrContains('The product ONE-M counts in USD; CAD is refused.');

        $medium->takeFrom($shirt);
    }

    public function testAnInheritedPriceStaysBelowTheChosenPrices(): void
    {
        $shirt = $this->oneLevel();
        $medium = Product::variant($shirt, 'ONE-M', ['size' => 'M']);
        $medium->payWhatYouWant(maximum: Money::of(2_600, Currency::of('CAD')));

        $shirt->reprice(Money::of(2_600, Currency::of('CAD')));
        self::assertTrue($medium->takeFrom($shirt));

        $shirt->reprice(Money::of(2_601, Currency::of('CAD')));
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The product ONE-M is paid from its base price up: its base price stays below its suggested price and its maximum.');

        $medium->takeFrom($shirt);
    }

    public function testAnInheritedPriceStaysBelowTheSuggestedPrice(): void
    {
        $shirt = $this->oneLevel();
        $medium = Product::variant($shirt, 'ONE-M', ['size' => 'M']);
        $medium->payWhatYouWant(Money::of(2_600, Currency::of('CAD')), Money::of(9_000, Currency::of('CAD')));

        $shirt->reprice(Money::of(2_700, Currency::of('CAD')));

        $this->expectException(InvalidValue::class);

        $medium->takeFrom($shirt);
    }

    public function testAnInheritedNameIsBounded(): void
    {
        $shirt = Product::create('ONE', ProductKind::Physical, str_repeat('n', 251), Money::of(2_500, Currency::of('CAD')), 'goods');
        $shirt->defineAxes(['size']);

        $medium = Product::variant($shirt, 'ONE-M', ['size' => 'M']);
        self::assertSame(255, mb_strlen($medium->name()));

        $shirt->rename(str_repeat('n', 252));
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A product name holds 1 to 255 characters, not blank.');

        $medium->takeFrom($shirt);
    }

    public function testAnAxisIsNeverAProperty(): void
    {
        $shirt = $this->plain();
        $shirt->defineProperties(['print', 'cut', 'print']);
        self::assertSame(['print', 'cut'], $shirt->properties());
        $shirt->defineProperties(['cut', 'cut', 'print']);
        self::assertSame(['cut', 'print'], $shirt->properties());

        try {
            $shirt->defineAxes(['colour', 'cut']);
            self::fail('An axis is no property.');
        } catch (InvalidValue $invalidValue) {
            self::assertSame('cut is an axis and a property of PLAIN: an axis gives each variant its SKU, a property is a fact its variants share and a buyer filters by.', $invalidValue->getMessage());
        }

        self::assertSame([], $shirt->axes());
        $shirt->defineAxes(['colour', 'size']);
        $shirt->defineProperties([]);
        self::assertSame([], $shirt->properties());

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('colour, size is an axis and a property of PLAIN');

        $shirt->defineProperties(['print', 'colour', 'size']);
    }

    public function testAPropertyIsAnAttributeName(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('"Print" is not an attribute name');

        $this->plain()->defineProperties(['print', 'Print']);
    }

    public function testThePropertiesAreBounded(): void
    {
        $plain = $this->plain();
        $names = array_map(static fn (int $index): string => 'p'.$index, range(1, Product::MAX_PROPERTIES));
        $plain->defineProperties([...$names, 'p1']);
        self::assertCount(Product::MAX_PROPERTIES, $plain->properties());

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A product has up to 50 properties.');

        $plain->defineProperties([...$names, 'more']);
    }

    public function testAnAxisIsNoAttribute(): void
    {
        $shirt = $this->shirt();
        $black = Product::subFamily($shirt, 'SHIRT-BLACK', ['colour' => 'black']);
        $medium = Product::variant($shirt, 'SHIRT-BLACK-M', ['colour' => 'black', 'size' => 'M'], subFamily: $black);
        $refusals = [
            'colour is an axis of SHIRT' => static fn () => $shirt->describe('colour', 'black'),
            'colour is an axis of SHIRT-BLACK' => static fn () => $black->describe('colour', 'noir'),
            'size is an axis of SHIRT-BLACK-M' => static fn () => $medium->describe('size', 'medium'),
        ];

        foreach ($refusals as $message => $refused) {
            try {
                $refused();
                self::fail('An axis takes its values as options.');
            } catch (InvalidValue $invalidValue) {
                self::assertSame($message.': its variants give it their values as options, not as an attribute.', $invalidValue->getMessage());
            }
        }

        $medium->describe('size', null);
        $medium->describe('fit', 'slim');
        self::assertSame(['fit' => 'slim'], $medium->attributes());
    }

    public function testAVariantTakesItsFamilysPropertiesAndType(): void
    {
        $shirt = $this->shirt();
        $black = Product::subFamily($shirt, 'SHIRT-BLACK', ['colour' => 'black']);
        $medium = Product::variant($shirt, 'SHIRT-BLACK-M', ['colour' => 'black', 'size' => 'M'], subFamily: $black);

        foreach ([$black, $medium] as $below) {
            foreach (['properties' => static fn () => $below->defineProperties(['cut']), 'type' => static fn () => $below->assignType('shirt')] as $what => $refused) {
                try {
                    $refused();
                    self::fail('A product below a family takes its '.$what.'.');
                } catch (InvalidValue $invalidValue) {
                    self::assertSame(\sprintf('The product %s takes its %s from its family.', $below->sku, $what), $invalidValue->getMessage());
                }
            }
        }
    }

    public function testAProductHasAType(): void
    {
        $plain = $this->plain();
        self::assertNull($plain->type());

        foreach (['book', '1st-edition.v2', 'a_b', str_repeat('t', 64)] as $type) {
            $plain->assignType($type);
            self::assertSame($type, $plain->type());
        }

        $plain->assignType(null);
        self::assertNull($plain->type());
    }

    #[DataProvider('invalidTypes')]
    public function testAnInvalidTypeIsRefused(string $type): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is not a product type: up to 64 lowercase letters, digits, "_", "-" or ".", starting with a letter or digit.', $type));

        $this->plain()->assignType($type);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'uppercase' => ['Book'];
        yield 'a leading dot' => ['.book'];
        yield 'too long' => [str_repeat('t', 65)];
        yield 'a line after' => ["book\n"];
        yield 'a space' => ['a book'];
    }

    public function testASubFamilyIsMadeOfNoParts(): void
    {
        $black = Product::subFamily($this->shirt(), 'SHIRT-BLACK', ['colour' => 'black']);

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The product SHIRT-BLACK is a sub-family: it is chosen through its variants, not made of parts.');

        $black->composeOf([ProductComponent::of('MUG')]);
    }

    public function testTheRefusalsOfTheStructureSayWhy(): void
    {
        self::assertSame('The family SHIRT has no sub-family for black / long yet: create it before its variants.', CatalogRefused::noSubFamily('SHIRT', ['colour' => 'black', 'sleeve' => 'long'])->getMessage());
        $previous = new RuntimeException('no kit');
        $refused = CatalogRefused::unknownType('book', $previous);
        self::assertSame('No product type is named book.', $refused->getMessage());
        self::assertSame($previous, $refused->getPrevious());
        self::assertNull(CatalogRefused::unknownType('book')->getPrevious());
    }

    /**
     * @return list<mixed>
     */
    private function fields(Product $product): array
    {
        return [$product->name(), $product->price->minorUnits, $product->taxCategory(), $product->channels(), $product->tracksSerialNumbers()];
    }

    private function shirt(string $sku = 'SHIRT'): Product
    {
        $shirt = Product::create($sku, ProductKind::Physical, 'T-shirt', Money::of(2_500, Currency::of('CAD')), 'goods');
        $shirt->defineAxes(['colour', 'size'], ['colour']);

        return $shirt;
    }

    private function threeAxes(): Product
    {
        $shirt = Product::create('SHIRT', ProductKind::Physical, 'T-shirt', Money::of(2_500, Currency::of('CAD')), 'goods');
        $shirt->defineAxes(['material', 'colour', 'size'], ['material', 'colour']);

        return $shirt;
    }

    private function oneLevel(): Product
    {
        $shirt = Product::create('ONE', ProductKind::Physical, 'T-shirt', Money::of(2_500, Currency::of('CAD')), 'goods');
        $shirt->defineAxes(['size']);

        return $shirt;
    }

    private function plain(): Product
    {
        return Product::create('PLAIN', ProductKind::Physical, 'Plain', Money::of(1_000, Currency::of('CAD')), 'goods');
    }
}
