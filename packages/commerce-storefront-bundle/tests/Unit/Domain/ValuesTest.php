<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Domain;

use Phil\CommerceStorefrontBundle\Domain\Exception\StorefrontRefused;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\CatalogueFilter;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\DeliveryOption;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use Phil\DddBundle\Domain\Exception\DomainError;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The values a buyer types, trimmed, bounded and refused by a rule that names no value.
 */
#[CoversClass(ShippingAddress::class)]
#[CoversClass(EmailAddress::class)]
#[CoversClass(CatalogueFilter::class)]
#[CoversClass(DeliveryOption::class)]
#[CoversClass(StorefrontRefused::class)]
final class ValuesTest extends TestCase
{
    public function testAnAddressIsTrimmedAndReadBack(): void
    {
        $address = ShippingAddress::of(' Ada ', ' 1 Main ', '  ', ' Montreal ', ' qc ', ' H2X 1Y4 ', ' ca ');

        self::assertSame(['name' => 'Ada', 'line1' => '1 Main', 'line2' => null, 'locality' => 'Montreal', 'region' => 'qc', 'postal_code' => 'H2X 1Y4', 'country' => 'CA'], $address->toArray());
        self::assertSame('CA-QC', $address->subdivision());
        self::assertEquals($address, ShippingAddress::fromArray($address->toArray()));
        self::assertSame('CA', ShippingAddress::of('Ada', '1 Main', null, 'Montreal', null, null, 'CA')->subdivision());
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function badAddresses(): iterable
    {
        yield 'no name' => [' ', '1 Main', 'Montreal', 'CA'];
        yield 'no line' => ['Ada', '', 'Montreal', 'CA'];
        yield 'no locality' => ['Ada', '1 Main', '', 'CA'];
        yield 'a country of three letters' => ['Ada', '1 Main', 'Montreal', 'CAN'];
        yield 'a country in digits' => ['Ada', '1 Main', 'Montreal', '12'];
        yield 'a line too long' => ['Ada', str_repeat('a', ShippingAddress::MAX_LENGTH + 1), 'Montreal', 'CA'];
        yield 'two lines in one' => ["Ada\nEvil", '1 Main', 'Montreal', 'CA'];
    }

    #[DataProvider('badAddresses')]
    public function testABadAddressIsRefused(string $name, string $line1, string $locality, string $country): void
    {
        $this->expectException(StorefrontRefused::class);

        ShippingAddress::of($name, $line1, null, $locality, null, null, $country);
    }

    public function testALineOfTheMostLengthPasses(): void
    {
        self::assertSame(ShippingAddress::MAX_LENGTH, mb_strlen(ShippingAddress::of('Ada', str_repeat('é', ShippingAddress::MAX_LENGTH), null, 'X', null, null, 'CA')->line1));
    }

    public function testAnAddressReadBackNeedsItsParts(): void
    {
        $this->expectException(StorefrontRefused::class);
        $this->expectExceptionMessageIsOrContains('"locality"');

        ShippingAddress::fromArray(['name' => 'Ada', 'line1' => '1 Main', 'locality' => 3, 'country' => 'CA']);
    }

    public function testAnAddressReadBackKeepsItsOptionalParts(): void
    {
        $address = ShippingAddress::fromArray(['name' => 'Ada', 'line1' => '1 Main', 'line2' => 'Apt 2', 'locality' => 'X', 'region' => 7, 'postal_code' => 'H2X', 'country' => 'CA']);

        self::assertSame('Apt 2', $address->line2);
        self::assertNull($address->region);
        self::assertSame('H2X', $address->postalCode);
    }

    public function testAnEmailAddress(): void
    {
        self::assertSame('ada@example.com', EmailAddress::of(' ada@example.com ')->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badEmails(): iterable
    {
        yield 'no at' => ['ada.example.com'];
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 61).'.ca'];
    }

    #[DataProvider('badEmails')]
    public function testABadEmailIsRefused(string $email): void
    {
        $this->expectException(StorefrontRefused::class);

        EmailAddress::of($email);
    }

    public function testARefusalIsADomainError(): void
    {
        self::assertInstanceOf(DomainError::class, StorefrontRefused::because('rule'));
        self::assertSame('rule', StorefrontRefused::because('rule')->getMessage());
    }

    public function testAFilterReadFromTheQueryString(): void
    {
        $filter = CatalogueFilter::fromQuery(['category' => ' dice ', 'available' => '1', 'min' => '500', 'max' => '1500']);

        self::assertSame('dice', $filter->category);
        self::assertTrue($filter->availableOnly);
        self::assertSame(['category' => 'dice', 'available' => '1', 'min' => '500', 'max' => '1500'], $filter->toQuery());
        self::assertFalse($filter->isEmpty());
        self::assertTrue($filter->acceptsPrice(500));
        self::assertTrue($filter->acceptsPrice(1_500));
        self::assertFalse($filter->acceptsPrice(499));
        self::assertFalse($filter->acceptsPrice(1_501));
    }

    public function testAMangledFilterIsLeftOut(): void
    {
        $filter = CatalogueFilter::fromQuery(['category' => ['x'], 'available' => 'yes', 'min' => '-1', 'max' => '1e3']);

        self::assertTrue($filter->isEmpty());
        self::assertSame([], $filter->toQuery());
        self::assertEquals(CatalogueFilter::none(), $filter);
        self::assertNull(CatalogueFilter::of('<script>')->category);
        self::assertNull(CatalogueFilter::of(str_repeat('a', CatalogueFilter::MAX_CATEGORY_LENGTH + 1))->category);
        self::assertSame(str_repeat('a', CatalogueFilter::MAX_CATEGORY_LENGTH), CatalogueFilter::of(str_repeat('a', CatalogueFilter::MAX_CATEGORY_LENGTH))->category);
        self::assertNull(CatalogueFilter::of('  ')->category);
        self::assertNull(CatalogueFilter::of(null, false, -5, -1)->maxPrice);
        self::assertSame(0, CatalogueFilter::of(null, false, 0)->minPrice);
        self::assertNull(CatalogueFilter::fromQuery(['min' => '1234567890123'])->minPrice);
        self::assertSame(123_456_789_012, CatalogueFilter::fromQuery(['min' => '123456789012'])->minPrice);
    }

    public function testAReversedRangeIsTurnedAround(): void
    {
        $filter = CatalogueFilter::of(null, false, 900, 100);

        self::assertSame([100, 900], [$filter->minPrice, $filter->maxPrice]);
        self::assertSame([5, 5], [CatalogueFilter::of(null, false, 5, 5)->minPrice, CatalogueFilter::of(null, false, 5, 5)->maxPrice]);
    }

    public function testAnOpenRangeAcceptsEveryPriceOnItsOpenSide(): void
    {
        self::assertTrue(CatalogueFilter::of(null, false, null, 100)->acceptsPrice(0));
        self::assertTrue(CatalogueFilter::of(null, false, 100)->acceptsPrice(\PHP_INT_MAX));
        self::assertFalse(CatalogueFilter::of(null, true)->isEmpty());
        self::assertFalse(CatalogueFilter::of(null, false, null, 1)->isEmpty());
        self::assertFalse(CatalogueFilter::of(null, false, 1)->isEmpty());
    }

    public function testADeliveryOption(): void
    {
        $cost = Money::of(500, Currency::of('CAD'));
        $option = DeliveryOption::of('post-1', 'Post', $cost);

        self::assertSame(['post-1', 'Post', $cost], [$option->code, $option->label, $option->cost]);
        self::assertSame('post-1', DeliveryOption::of('post-1', ' ', $cost)->label);
        self::assertSame(str_repeat('a', 64), DeliveryOption::of(str_repeat('a', 64), 'A', $cost)->code);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function badOptions(): iterable
    {
        yield 'empty code' => ['', 0];
        yield 'code too long' => [str_repeat('a', 65), 0];
        yield 'code with a space' => ['post office', 0];
        yield 'negative cost' => ['post', -1];
    }

    #[DataProvider('badOptions')]
    public function testABadDeliveryOptionIsRefused(string $code, int $cost): void
    {
        $this->expectException(StorefrontRefused::class);

        DeliveryOption::of($code, 'Post', Money::of($cost, Currency::of('CAD')));
    }

    public function testAnAddressIsReadBackWhateverItsOptionalPartsAre(): void
    {
        $address = ShippingAddress::fromArray(['name' => 'Ada', 'line1' => '1 Main', 'locality' => 'Montreal', 'country' => 'CA']);

        self::assertNull($address->line2);
        self::assertNull($address->region);
        self::assertNull($address->postalCode);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function incompleteAddresses(): iterable
    {
        yield 'no name' => [['line1' => '1 Main', 'locality' => 'Montreal', 'country' => 'CA']];
        yield 'no line' => [['name' => 'Ada', 'locality' => 'Montreal', 'country' => 'CA']];
        yield 'no locality' => [['name' => 'Ada', 'line1' => '1 Main', 'country' => 'CA']];
        yield 'no country' => [['name' => 'Ada', 'line1' => '1 Main', 'locality' => 'Montreal']];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('incompleteAddresses')]
    public function testAnIncompleteAddressIsRefused(array $data): void
    {
        $this->expectException(StorefrontRefused::class);

        ShippingAddress::fromArray($data);
    }

    public function testAnEmailAddressOfTheLongestSizeIsKept(): void
    {
        $email = str_repeat('a', 64).'@'.str_repeat('b', 63).'.'.str_repeat('c', 63).'.'.str_repeat('d', 58).'.ca';

        self::assertSame(EmailAddress::MAX_LENGTH, \strlen($email));
        self::assertSame($email, EmailAddress::of($email)->value);
    }

    public function testTheCategoryOfAFilterIsOneWord(): void
    {
        self::assertSame('été', CatalogueFilter::of('été')->category);
        self::assertSame('a.b:c-d_9', CatalogueFilter::of('a.b:c-d_9')->category);
        self::assertNull(CatalogueFilter::of('dice<b>')->category, 'The end of the category is checked.');
        self::assertNull(CatalogueFilter::of('x<b')->category, 'The start of the category is checked.');
        self::assertNull(CatalogueFilter::of('a b')->category);
    }

    public function testAFilterKeepsWhatItIsGiven(): void
    {
        self::assertFalse(CatalogueFilter::of()->availableOnly);
        self::assertNull(CatalogueFilter::of(null, false, -5)->minPrice);
        self::assertSame(0, CatalogueFilter::of(null, false, null, 0)->maxPrice);
        self::assertNull(CatalogueFilter::fromQuery(['min' => "123\n"])->minPrice, 'A number is its digits and nothing after them.');
        self::assertSame(100, CatalogueFilter::of(null, false, 900, 100)->minPrice);
        self::assertSame(900, CatalogueFilter::of(null, false, 900, 100)->maxPrice);
    }

    public function testAnIdentifierEndsWhereItIsWritten(): void
    {
        $this->expectException(StorefrontRefused::class);

        DeliveryOption::of("post-1\n", 'Post', Money::of(0, Currency::of('CAD')));
    }
}
